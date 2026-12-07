<?php

namespace App\Support\Quality;

use App\Models\Godown;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\QualityDisposition;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Support\Facades\DB;

/**
 * The hold/disposition workflow (PLAN Phase 6, M6, doc §7.5 / §15).
 *
 * Held quantity from a GRN line **never entered the stock ledger** (Phase 5),
 * so a hold is consumed here rather than reversed:
 *
 *     goods_receipt_item.held_quantity == Σ disposition.quantity
 *
 * Rules enforced by this class:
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
