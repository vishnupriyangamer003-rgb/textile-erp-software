<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\Quality;

use App\Models\Godown;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\Location;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Support\Facades\DB;

/**
 * The quality workflow (PLAN Phase 6, M6, doc §7.5 / §13.1 / §15).
 *
 * Two halves, one class, because both decide what a past reading means:
 *
 *  1. **inspection** — `saveResults()` snapshots each criterion onto its
 *     result row and stores `is_pass`; `complete()` enforces the disjoint
 *     partition `inspected = accepted + rejected + held`, requires every
 *     mandatory reading, and refuses a verdict that contradicts the data.
 *  2. **disposition** — held quantity from a GRN line **never entered the
 *     stock ledger** (Phase 5), so a hold is consumed here rather than
 *     reversed:
 *
 *         goods_receipt_item.held_quantity == Σ disposition.quantity
 *
 * Rules enforced by the disposition half:
 *
 *  - **a disposition is gated on the inspection that decided the hold** —
 *    without one, nothing may leave the hold (PLAN §Phase 6 test:
 *    "disposition required to release"),
 *  - **only `release` posts stock**, and only through
 *    {@see StockPostingService::receive()} at a chosen godown/location;
 *    `rework` and `reject` post nothing at all, which is what stops a rework
 *    loop from double-counting,
 *  - **the receipt line is locked** for the whole decision, so two operators
 *    disposing the same hold at the same time serialise and the second one
 *    sees the first (no overspend),
 *  - nothing is written unless the whole decision fits inside the remaining
 *    hold.
 *
 * The ledger is never touched any other way: this class holds no
 * `StockBalance` / `StockMovement` writes of its own.
 */
class QualityService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
    ) {}

    /**
     * Consume part of a GRN line's hold with one release / rework / reject.
     *
     * Required in `$data`: `disposition`, `quantity`, `reason`, `inspection_id`.
     * `release` additionally requires `godown_id` (+ optional `location_id`).
     * Optional: `branch_id`, `notes`, `department_id`.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws QualityException
     * @throws InventoryException when a release address is unusable
     */
    public function disposition(GoodsReceiptItem $item, array $data, User $actor): QualityDisposition
    {
        return DB::transaction(function () use ($item, $data, $actor): QualityDisposition {
            // Lock the hold itself: two concurrent decisions on the same line
            // must serialise, or the second would spend what the first spent.
            $line = GoodsReceiptItem::query()
                ->whereKey($item->id)
                ->lockForUpdate()
                ->first();

            if ($line === null) {
                throw new QualityException('That receipt line no longer exists.');
            }

            $type = trim((string) ($data['disposition'] ?? ''));

            if (! in_array($type, QualityDisposition::DISPOSITIONS, true)) {
                throw new QualityException("Unknown disposition '{$type}' — use release, rework or reject.");
            }

            $quantity = round((float) ($data['quantity'] ?? 0), self::PRECISION);

            if ($quantity <= 0) {
                throw new QualityException('A disposition quantity must be greater than zero.');
            }

            $reason = trim((string) ($data['reason'] ?? ''));

            if ($reason === '') {
                throw new QualityException('A disposition needs a reason — the hold must explain itself.');
            }

            $inspection = $this->resolveInspection($data, (int) $line->company_id, $line);

            $held = round((float) $line->held_quantity, self::PRECISION);
            $disposed = $this->disposedTotal((int) $line->id);
            $remaining = round($held - $disposed, self::PRECISION);

            if ($remaining <= 0) {
                throw new QualityException(sprintf(
                    'Line %d is fully dispositioned: %s held, %s already decided.',
                    $line->line_no,
                    $this->fmt($held),
                    $this->fmt($disposed),
                ));
            }

            if ($quantity > $remaining) {
                throw new QualityException(sprintf(
                    'Cannot disposition %s: only %s of the %s held on line %d is still undecided.',
                    $this->fmt($quantity),
                    $this->fmt($remaining),
                    $this->fmt($held),
                    $line->line_no,
                ));
            }

            $movement = null;
            $godownId = null;
            $locationId = null;

            if ($type === QualityDisposition::DISPOSITION_RELEASE) {
                $godownId = $this->resolveGodown($data, (int) $line->company_id);
                $locationId = $this->resolveLocation($data, (int) $line->company_id);

                // Rejected/held stock only becomes freely available stock
                // through this path (doc §7.5) — never a balance edit.
                $movement = $this->stockPosting->receive([
                    'company_id' => (int) $line->company_id,
                    'product_id' => (int) $line->product_id,
                    'product_variant_id' => $line->product_variant_id,
                    'godown_id' => $godownId,
                    'location_id' => $locationId,
                    'department_id' => $this->nullableInt($data['department_id'] ?? null),
                    'quantity' => $quantity,
                    'reference' => $inspection->inspection_number,
                    'note' => trim((string) ($data['notes'] ?? '')) ?: "Quality release of {$this->fmt($quantity)} from hold",
                    'reason' => $reason,
                    'user_id' => $actor->id,
                ]);
            }

            $attributes = [
                'company_id' => (int) $line->company_id,
                'branch_id' => $this->nullableInt($data['branch_id'] ?? null) ?? $line->goodsReceipt?->branch_id,
                'inspection_id' => $inspection->id,
                'goods_receipt_item_id' => $line->id,
                'disposition' => $type,
                'quantity' => $quantity,
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'reason' => $reason,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'stock_movement_id' => $movement?->id,
                'disposed_by' => $actor->id,
                'disposed_at' => now(),
            ];

            return QualityDisposition::create($attributes);
        });
    }

    /**
     * Save the measured readings of an inspection, snapshotting the criterion
     * onto each row (name, type, unit, band, mandatory flag) and storing the
     * verdict so a later edit to the standard can never rewrite it.
     *
     * @param  array<int, array<string, mixed>>  $rows
     *
     * @throws QualityException
     */
    public function saveResults(Inspection $inspection, array $rows, User $actor): Inspection
    {
        if ($inspection->status !== Inspection::STATUS_DRAFT) {
            throw new QualityException("Inspection {$inspection->inspection_number} is already completed — its readings are frozen.");
        }

        return DB::transaction(function () use ($inspection, $rows, $actor): Inspection {
            foreach ($rows as $row) {
                $criterionId = $this->nullableInt($row['quality_criterion_id'] ?? null);

                if ($criterionId === null) {
                    continue;
                }

                $criterion = QualityCriterion::query()
                    ->where('id', $criterionId)
                    ->where('company_id', (int) $inspection->company_id)
                    ->first();

                if ($criterion === null) {
                    throw new QualityException('One of the criteria no longer exists in this company.');
                }

                $text = $this->nullableTrimmed($row['measured_text'] ?? null);
                $value = $row['measured_value'] ?? null;
                $numeric = $criterion->isNumeric();

                InspectionResult::query()->updateOrCreate(
                    [
                        'inspection_id' => $inspection->id,
                        'quality_criterion_id' => $criterion->id,
                    ],
                    [
                        'company_id' => (int) $inspection->company_id,
                        'criterion_name' => $criterion->name,
                        'data_type' => $criterion->data_type,
                        'unit_id' => $criterion->unit_id,
                        'min_value' => $criterion->min_value,
                        'max_value' => $criterion->max_value,
                        'is_mandatory' => $criterion->is_mandatory,
                        'measured_value' => $numeric && $value !== null && $value !== '' ? (float) $value : null,
                        'measured_text' => $numeric ? null : $text,
                        'is_pass' => $this->evaluatePass($criterion, $value, $text),
                        'note' => $this->nullableTrimmed($row['note'] ?? null),
                    ],
                );
            }

            if ($inspection->inspected_by === null) {
                $inspection->forceFill([
                    'inspected_by' => $actor->id,
                    'inspected_at' => now(),
                ])->save();
            }

            return $inspection->fresh(['results', 'standard.criteria']);
        });
    }

    /**
     * Sign an inspection off: the quantities must balance as the doc §7.5
     * disjoint partition, every mandatory criterion must have a reading, and
     * the verdict must agree with what was measured.
     *
     * @param  array<string, mixed>  $data  `result`, `accepted_quantity`, `rejected_quantity`, `held_quantity`, `defect_summary`, `notes`
     *
     * @throws QualityException
     */
    public function complete(Inspection $inspection, array $data, User $actor): Inspection
    {
        return DB::transaction(function () use ($inspection, $data, $actor): Inspection {
            $locked = Inspection::query()->whereKey($inspection->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new QualityException('That inspection no longer exists.');
            }

            if ($locked->status !== Inspection::STATUS_DRAFT) {
                throw new QualityException("Inspection {$locked->inspection_number} is already completed.");
            }

            $inspected = round((float) $locked->inspected_quantity, self::PRECISION);
            $accepted = round((float) ($data['accepted_quantity'] ?? $locked->accepted_quantity), self::PRECISION);
            $rejected = round((float) ($data['rejected_quantity'] ?? $locked->rejected_quantity), self::PRECISION);
            $held = round((float) ($data['held_quantity'] ?? $locked->held_quantity), self::PRECISION);

            if ($accepted < 0 || $rejected < 0 || $held < 0) {
                throw new QualityException('Accepted, rejected and held quantities cannot be negative.');
            }

            if (round($accepted + $rejected + $held, self::PRECISION) !== $inspected) {
                throw new QualityException(sprintf(
                    'Quantities must balance: accepted %s + rejected %s + held %s = %s, but %s was inspected.',
                    $this->fmt($accepted),
                    $this->fmt($rejected),
                    $this->fmt($held),
                    $this->fmt($accepted + $rejected + $held),
                    $this->fmt($inspected),
                ));
            }

            $result = trim((string) ($data['result'] ?? ''));

            if (! in_array($result, [Inspection::RESULT_PASS, Inspection::RESULT_FAIL, Inspection::RESULT_HOLD], true)) {
                throw new QualityException("Pick a verdict — pass, fail or hold (got '{$result}').");
            }

            if ($result === Inspection::RESULT_PASS && ($held > 0 || $rejected > 0)) {
                throw new QualityException('A passing inspection accepts everything: rejected and held must both be zero.');
            }

            if ($result === Inspection::RESULT_FAIL && $accepted > 0) {
                throw new QualityException('A failing inspection accepts nothing: accepted must be zero.');
            }

            if ($result === Inspection::RESULT_HOLD && $held <= 0) {
                throw new QualityException('A hold needs held quantity — there would be nothing left to disposition.');
            }

            $this->assertMandatoryCriteriaRead($locked);

            $failed = (int) $locked->results()->where('is_pass', false)->count();

            if ($result === Inspection::RESULT_PASS && $failed > 0) {
                throw new QualityException("{$failed} measured criterion/criteria failed — the inspection cannot pass.");
            }

            $locked->forceFill([
                'accepted_quantity' => $accepted,
                'rejected_quantity' => $rejected,
                'held_quantity' => $held,
                'result' => $result,
                'status' => Inspection::STATUS_COMPLETED,
                'defect_summary' => $this->nullableTrimmed($data['defect_summary'] ?? $locked->defect_summary),
                'notes' => $this->nullableTrimmed($data['notes'] ?? $locked->notes),
                'inspected_by' => $locked->inspected_by ?? $actor->id,
                'inspected_at' => $locked->inspected_at ?? now(),
                'completed_by' => $actor->id,
                'completed_at' => now(),
            ])->save();

            return $locked->fresh(['results', 'standard.criteria', 'goodsReceipt', 'goodsReceiptItem', 'product', 'unit']);
        });
    }

    /** Next per-company inspection number: `INS-000001`, collision-checked. */
    public function nextInspectionNumber(int $companyId): string
    {
        $next = (int) Inspection::query()->where('company_id', $companyId)->max('id') + 1;

        do {
            $candidate = 'INS-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            Inspection::query()
                ->where('company_id', $companyId)
                ->where('inspection_number', $candidate)
                ->exists()
        );

        return $candidate;
    }

    /**
     * Σ dispositions already taken against a receipt line, in stock units of
     * the line (all dispositions are recorded in the line's own unit).
     */
    public function disposedTotal(int $goodsReceiptItemId): float
    {
        return round(
            (float) QualityDisposition::query()
                ->where('goods_receipt_item_id', $goodsReceiptItemId)
                ->sum('quantity'),
            self::PRECISION,
        );
    }

    /** What is still undecided: `held − Σ dispositions`. */
    public function remainingHold(int $goodsReceiptItemId): float
    {
        $line = GoodsReceiptItem::query()->findOrFail($goodsReceiptItemId);

        return round((float) $line->held_quantity - $this->disposedTotal($goodsReceiptItemId), self::PRECISION);
    }

    /**
     * The explicit equation the UI must preview before submit (PLAN §2.1):
     *
     *     held = released + reworked + rejected + remaining
     *
     * @return array{held: float, released: float, reworked: float, rejected: float, remaining: float}
     */
    public function dispositionTotals(GoodsReceiptItem $line): array
    {
        $byType = QualityDisposition::query()
            ->where('goods_receipt_item_id', $line->id)
            ->selectRaw('disposition, SUM(quantity) as total')
            ->groupBy('disposition')
            ->pluck('total', 'disposition');

        $held = round((float) $line->held_quantity, self::PRECISION);
        $released = round((float) ($byType[QualityDisposition::DISPOSITION_RELEASE] ?? 0), self::PRECISION);
        $reworked = round((float) ($byType[QualityDisposition::DISPOSITION_REWORK] ?? 0), self::PRECISION);
        $rejected = round((float) ($byType[QualityDisposition::DISPOSITION_REJECT] ?? 0), self::PRECISION);

        return [
            'held' => $held,
            'released' => $released,
            'reworked' => $reworked,
            'rejected' => $rejected,
            'remaining' => round($held - $released - $reworked - $rejected, self::PRECISION),
        ];
    }

    // ------------------------------------------------------------- internals

    /**
     * Does one reading sit inside its criterion's band?
     *
     * Numeric criteria compare inclusively against the snapshotted
     * `min_value` / `max_value` (an open end is simply not compared);
     * boolean criteria pass on a truthy reading; text and date criteria have
     * no band, so producing a reading is the whole check — their gate is the
     * mandatory flag.
     *
     * @param  array<string, mixed>  $row
     */
    private function evaluatePass(QualityCriterion $criterion, mixed $value, ?string $text): bool
    {
        if ($criterion->isNumeric()) {
            if ($value === null || $value === '') {
                return false;
            }

            $number = (float) $value;

            if ($criterion->min_value !== null && $number < $criterion->min_value) {
                return false;
            }

            if ($criterion->max_value !== null && $number > $criterion->max_value) {
                return false;
            }

            return true;
        }

        if ($criterion->data_type === QualityCriterion::TYPE_BOOLEAN) {
            return in_array(strtolower((string) $text), ['1', 'true', 'yes', 'y', 'pass'], true);
        }

        return $text !== null && $text !== '';
    }

    /**
     * Every mandatory criterion of the standard must carry a reading before
     * the inspection can be signed off.
     *
     * @throws QualityException
     */
    private function assertMandatoryCriteriaRead(Inspection $inspection): void
    {
        $standardId = $inspection->quality_standard_id;

        if ($standardId === null) {
            return;
        }

        $criteria = QualityCriterion::query()
            ->where('quality_standard_id', $standardId)
            ->where('is_mandatory', true)
            ->pluck('id', 'name');

        if ($criteria->isEmpty()) {
            return;
        }

        $read = InspectionResult::query()
            ->where('inspection_id', $inspection->id)
            ->whereIn('quality_criterion_id', $criteria->values())
            ->pluck('quality_criterion_id')
            ->map(fn ($id) => (int) $id);

        // `pluck('id', 'name')` keys the collection by name, so the reject has
        // to compare against the criterion *ids* it holds as values.
        $missing = $criteria->reject(fn ($id) => $read->contains((int) $id))->keys();

        if ($missing->isNotEmpty()) {
            throw new QualityException('Missing reading for mandatory criterion/criteria: '.$missing->implode(', ').'.');
        }
    }

    /**
     * The inspection that authorised this hold — mandatory, same company, and
     * pointed at the very line being dispositioned when it knows its lot.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws QualityException
     */
    private function resolveInspection(array $data, int $companyId, GoodsReceiptItem $line): Inspection
    {
        $inspectionId = $this->nullableInt($data['inspection_id'] ?? null);

        if ($inspectionId === null) {
            throw new QualityException('A disposition needs the inspection that decided the hold — nothing may be released without it.');
        }

        $inspection = Inspection::query()
            ->where('id', $inspectionId)
            ->where('company_id', $companyId)
            ->first();

        if ($inspection === null) {
            throw new QualityException('That inspection does not exist in this company.');
        }

        if ($inspection->status !== Inspection::STATUS_COMPLETED) {
            throw new QualityException("Inspection {$inspection->inspection_number} is still a draft — complete it before dispositioning.");
        }

        // PLAN §Phase 6: "Direct GRN/lot → Inspection → Disposition link".
        // The inspection must actually be ABOUT this lot — narrowest link wins.
        if ($inspection->goods_receipt_item_id !== null) {
            if ((int) $inspection->goods_receipt_item_id !== (int) $line->id) {
                throw new QualityException('That inspection belongs to a different receipt line.');
            }
        } elseif ($inspection->goods_receipt_id !== null) {
            if ((int) $inspection->goods_receipt_id !== (int) $line->goods_receipt_id) {
                throw new QualityException('That inspection belongs to a different goods receipt.');
            }
        } elseif ($inspection->product_id !== null) {
            if ((int) $inspection->product_id !== (int) $line->product_id) {
                throw new QualityException('That inspection was taken on a different product.');
            }
        } else {
            throw new QualityException("Inspection {$inspection->inspection_number} is not linked to this lot — it cannot authorise a disposition.");
        }

        return $inspection;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws QualityException
     */
    private function resolveGodown(array $data, int $companyId): int
    {
        $godownId = $this->nullableInt($data['godown_id'] ?? null);

        if ($godownId === null) {
            throw new QualityException('Releasing stock needs a godown to release it into.');
        }

        $ok = Godown::query()
            ->where('id', $godownId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->exists();

        if (! $ok) {
            throw new QualityException('The release godown is missing, inactive, or belongs to another company.');
        }

        return $godownId;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveLocation(array $data, int $companyId): ?int
    {
        $locationId = $this->nullableInt($data['location_id'] ?? null);

        if ($locationId === null) {
            return null;
        }

        $godownId = $this->nullableInt($data['godown_id'] ?? null);

        $ok = Location::query()
            ->where('id', $locationId)
            ->where('company_id', $companyId)
            ->when($godownId !== null, fn ($query) => $query->where('godown_id', $godownId))
            ->where('is_active', true)
            ->exists();

        if (! $ok) {
            throw new QualityException('The release location does not belong to the chosen godown, is inactive, or belongs to another company.');
        }

        return $locationId;
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, self::PRECISION, '.', ''), '0'), '.');
    }
}
