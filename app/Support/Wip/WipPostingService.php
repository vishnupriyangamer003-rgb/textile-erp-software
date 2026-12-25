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

namespace App\Support\Wip;

use App\Models\Department;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderStage;
use App\Models\ProductionStage;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductionStageTransfer;
use App\Support\Inventory\StockPostingService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * THE single writer of WIP (PLAN Phase 10, §10.3) — the mirror of
 * {@see StockPostingService} for the floor.
 *
 * Guarantees, one for one with stock:
 *  - **atomic** — every method runs in ONE `DB::transaction()`: ledger rows
 *    (`production_stage_entries`) and the derived balance
 *    (`production_stage_balances`) are written together or not at all,
 *  - **locked** — both sides of a move are fetched with `lockForUpdate()`
 *    in a deterministic (stage, department) order, so opposite moves can
 *    never deadlock and a concurrent posting sees the first one,
 *  - **never negative** — no bucket may ever drop below zero; the refusal
 *    is thrown BEFORE anything is written,
 *  - **append-only** — `ProductionStageEntry` throws on update/delete, so
 *    history is fixed; a correction is a NEW `adjust` row with a reason,
 *  - **derived** — a balance row always equals the sum of its ledger rows
 *    per bucket (`violations()` / `assertInvariants()` prove it).
 *
 * Dimensions stay distinct (doc 12.2 / §15): stage + department key the
 * balance, while godown/location/package only annotate where the material
 * physically sat (decision D1). One unit per order (decision D2): every
 * quantity is in `production_orders.stock_unit_id`.
 */
class WipPostingService
{
    /** Decimal places shared with the decimal(20,6) columns. */
    public const PRECISION = 6;

    private const EPSILON = 0.0000005;

    /** Reason stamped on the automatic top-up of decision D5 (doc 11.3). */
    public const EXCESS_REASON = 'Excess production above plan';

    // =========================================================== writing

    /**
     * Put a batch ON the floor: `+quantity` good at one order stage
     * (decision D3 — `start()` posts the planned quantity at stage 1).
     *
     * @param  array<string, mixed>  $attributes  department_id, godown_id,
     *                                            location_id, package_id,
     *                                            reason, notes, user_id
     *
     * @throws WipException
     */
    public function enter(ProductionOrder $order, ProductionOrderStage $stage, float $quantity, array $attributes = []): ProductionStageEntry
    {
        $quantity = $this->magnitude($quantity, 'Putting a batch on the floor');
        $this->assertStageBelongsToOrder($order, $stage);

        $stageId = $this->stageIdOf($stage);
        $departmentId = $this->departmentOf($stage, $attributes);
        $orderStageId = (int) $stage->id;

        return DB::transaction(function () use ($order, $stageId, $departmentId, $orderStageId, $quantity, $attributes): ProductionStageEntry {
            $balance = $this->lockBalance($order, $stageId, $departmentId);
            $this->applyDelta($balance, ProductionStageEntry::BUCKET_GOOD, $quantity);

            return $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => ProductionStageEntry::TYPE_INWARD,
                'bucket' => ProductionStageEntry::BUCKET_GOOD,
                'quantity' => $quantity,
                'reason' => $attributes['reason'] ?? null,
                'notes' => $attributes['notes'] ?? 'Batch put on the floor',
            ], $attributes);
        });
    }

    /**
     * Move quantity between two (stage, department) positions — the partial
     * move of doc 12.4. Writes the header PLUS two signed legs in one
     * transaction, so both sides always reconcile to one event (I2).
     *
     * @param  array<string, mixed>  $attributes  source_department_id,
     *                                            destination_department_id,
     *                                            bucket, reason, user_id,
     *                                            godown_id, location_id, notes
     *
     * @throws WipException
     */
    public function transfer(ProductionOrder $order, ProductionOrderStage $from, ProductionOrderStage $to, float $quantity, array $attributes = []): ProductionStageTransfer
    {
        $quantity = $this->magnitude($quantity, 'Moving WIP');
        $this->assertStageBelongsToOrder($order, $from);
        $this->assertStageBelongsToOrder($order, $to);

        $bucket = (string) ($attributes['bucket'] ?? ProductionStageEntry::BUCKET_GOOD);

        if (! in_array($bucket, ProductionStageEntry::BUCKETS, true)) {
            throw new WipException("Unknown WIP bucket '{$bucket}'.");
        }

        $sourceStageId = $this->stageIdOf($from);
        $destinationStageId = $this->stageIdOf($to);
        $sourceDepartmentId = $this->departmentOf($from, $attributes, 'source_department_id');
        $destinationDepartmentId = $this->departmentOf($to, $attributes, 'destination_department_id');

        if ($sourceStageId === $destinationStageId && $sourceDepartmentId === $destinationDepartmentId) {
            throw new WipException('A transfer needs two different positions (stage or department must change).');
        }

        return DB::transaction(function () use ($order, $from, $to, $quantity, $attributes, $bucket, $sourceStageId, $destinationStageId, $sourceDepartmentId, $destinationDepartmentId): ProductionStageTransfer {
            // Lock BOTH sides in a deterministic order so opposite moves
            // can never deadlock (same rule as StockPostingService).
            $pairs = [[$sourceStageId, $sourceDepartmentId], [$destinationStageId, $destinationDepartmentId]];
            usort($pairs, static fn (array $a, array $b): int => [$a[0] ?? -1, $a[1] ?? -1] <=> [$b[0] ?? -1, $b[1] ?? -1]);

            $locks = [];
            foreach ($pairs as [$stageId, $departmentId]) {
                $key = $this->positionKey($stageId, $departmentId);
                $locks[$key] ??= $this->lockBalance($order, $stageId, $departmentId);
            }

            $source = $locks[$this->positionKey($sourceStageId, $sourceDepartmentId)];
            $destination = $locks[$this->positionKey($destinationStageId, $destinationDepartmentId)];

            $sourceBefore = $this->bucketValue($source, $bucket);

            if ($sourceBefore - $quantity < -self::EPSILON) {
                throw new WipException(sprintf(
                    'Cannot move %s: only %s %s left at %s.',
                    $this->fmt($quantity),
                    $this->fmt($sourceBefore),
                    $bucket,
                    $this->positionLabel($order, $sourceStageId, $sourceDepartmentId),
                ));
            }

            $transfer = ProductionStageTransfer::create([
                'company_id' => (int) $order->company_id,
                'production_order_id' => (int) $order->id,
                'source_stage_id' => $sourceStageId,
                'destination_stage_id' => $destinationStageId,
                'source_department_id' => $sourceDepartmentId,
                'destination_department_id' => $destinationDepartmentId,
                'quantity' => $quantity,
                'unit_id' => (int) $order->stock_unit_id,
                'is_partial' => ($sourceBefore - $quantity) > self::EPSILON,
                'reason' => $this->nullableTrimmed($attributes['reason'] ?? null),
                'initiated_by' => $this->intOrNull($attributes['user_id'] ?? null),
                'transferred_at' => now(),
                'notes' => $this->nullableTrimmed($attributes['notes'] ?? null),
            ]);

            $sourceLeg = $this->writeEntry($order, $sourceStageId, $sourceDepartmentId, $this->orderStageIdFor($from, $attributes, 'source_order_stage_id'), [
                'type' => ProductionStageEntry::TYPE_TRANSFER,
                'bucket' => $bucket,
                'quantity' => -$quantity,
                'transfer_id' => $transfer->id,
                'reason' => $transfer->reason,
                'notes' => $transfer->notes,
            ], $attributes);

            $this->applyDelta($source, $bucket, -$quantity);

            $destinationLeg = $this->writeEntry($order, $destinationStageId, $destinationDepartmentId, $this->orderStageIdFor($to, $attributes, 'destination_order_stage_id'), [
                'type' => ProductionStageEntry::TYPE_TRANSFER,
                'bucket' => $bucket,
                'quantity' => $quantity,
                'transfer_id' => $transfer->id,
                'related_entry_id' => $sourceLeg->id,
                'reason' => $transfer->reason,
                'notes' => $transfer->notes,
            ], $attributes);

            $this->applyDelta($destination, $bucket, $quantity);

            return $transfer;
        });
    }

    /**
     * Stage-completion hook (decision D4): sweep ALL remaining good WIP at
     * one order stage to the next one. Returns null — a deliberate no-op —
     * when the order has no WIP rows, nothing is left, or the position
     * would not change, which is what keeps Phase 9 behaviour intact.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws WipException
     */
    public function advance(ProductionOrder $order, ProductionOrderStage $from, ProductionOrderStage $to, array $attributes = []): ?ProductionStageTransfer
    {
        if (! $order->hasWip()) {
            return null;
        }

        $this->assertStageBelongsToOrder($order, $from);
        $this->assertStageBelongsToOrder($order, $to);

        $sourceStageId = $this->stageIdOf($from);
        $destinationStageId = $this->stageIdOf($to);
        $sourceDepartmentId = $this->departmentOf($from, $attributes, 'source_department_id');
        $destinationDepartmentId = $this->departmentOf($to, $attributes, 'destination_department_id');

        if ($sourceStageId === $destinationStageId && $sourceDepartmentId === $destinationDepartmentId) {
            return null;
        }

        $rows = $this->positionsAtStage($order, $sourceStageId)
            ->filter(static fn (ProductionStageBalance $balance): bool => $balance->good_quantity > self::EPSILON);

        $last = null;

        foreach ($rows as $balance) {
            $rowDepartmentId = $balance->department_id !== null ? (int) $balance->department_id : null;

            // The source position IS the balance row's own (stage, department).
            if ($sourceStageId === $destinationStageId && $rowDepartmentId === $destinationDepartmentId) {
                continue;
            }

            $rowAttributes = $attributes;
            $rowAttributes['source_department_id'] = $rowDepartmentId;
            $rowAttributes['destination_department_id'] = $destinationDepartmentId;

            $last = $this->transfer($order, $from, $to, (float) $balance->good_quantity, $rowAttributes);
        }

        return $last;
    }

    /**
     * Material coming back onto the floor at a stage (`+good`), e.g. a
     * batch returned from a previous stage or found in stores.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws WipException
     */
    public function returnToStage(ProductionOrder $order, ProductionOrderStage $stage, float $quantity, array $attributes = []): ProductionStageEntry
    {
        $quantity = $this->magnitude($quantity, 'Returning material to the floor');
        $this->assertStageBelongsToOrder($order, $stage);

        $stageId = $this->stageIdOf($stage);
        $departmentId = $this->departmentOf($stage, $attributes);
        $orderStageId = (int) $stage->id;

        return DB::transaction(function () use ($order, $stageId, $departmentId, $orderStageId, $quantity, $attributes): ProductionStageEntry {
            $balance = $this->lockBalance($order, $stageId, $departmentId);
            $this->applyDelta($balance, ProductionStageEntry::BUCKET_GOOD, $quantity);

            return $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => ProductionStageEntry::TYPE_RETURN,
                'bucket' => ProductionStageEntry::BUCKET_GOOD,
                'quantity' => $quantity,
                'reason' => $this->nullableTrimmed($attributes['reason'] ?? null) ?? 'Returned to the floor',
                'notes' => $attributes['notes'] ?? null,
            ], $attributes);
        });
    }

    /**
     * Signed correction with a MANDATORY reason — the balance is never
     * edited directly, a correction is always a new ledger row (I4).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws WipException
     */
    public function adjust(
        ProductionOrder $order,
        ProductionOrderStage $stage,
        string $bucket,
        float $delta,
        string $reason,
        array $attributes = [],
    ): ProductionStageEntry {
        if (trim($reason) === '') {
            throw new WipException('An adjustment needs a reason — the ledger must explain itself.');
        }

        if (! in_array($bucket, ProductionStageEntry::BUCKETS, true)) {
            throw new WipException("Unknown WIP bucket '{$bucket}'.");
        }

        $delta = round($delta, self::PRECISION);

        if ($delta === 0.0) {
            throw new WipException('An adjustment must change the quantity (+ found / − missing).');
        }

        $this->assertStageBelongsToOrder($order, $stage);

        $stageId = $this->stageIdOf($stage);
        $departmentId = $this->departmentOf($stage, $attributes);
        $orderStageId = (int) $stage->id;

        return DB::transaction(function () use ($order, $stageId, $departmentId, $orderStageId, $bucket, $delta, $reason, $attributes): ProductionStageEntry {
            $balance = $this->lockBalance($order, $stageId, $departmentId);
            $this->applyDelta($balance, $bucket, $delta);

            return $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => ProductionStageEntry::TYPE_ADJUST,
                'bucket' => $bucket,
                'quantity' => $delta,
                'reason' => $reason,
                'notes' => $attributes['notes'] ?? null,
            ], $attributes);
        });
    }

    /**
     * Record a rejected / reworked / scrapped lot: leaves the good bucket
     * and lands in the matching one, always paired with a
     * `production_stage_rejections` row that names the reason (doc 12.4 —
     * rejections tracked INDEPENDENTLY from good WIP).
     *
     * @param  array<string, mixed>  $attributes  department_id, inspection_id,
     *                                            detected_by, notes, user_id
     *
     * @throws WipException
     */
    public function reject(ProductionOrder $order, ProductionOrderStage $stage, float $quantity, string $reason, array $attributes = []): ProductionStageRejection
    {
        return $this->moveToBucket($order, $stage, $quantity, $reason, ProductionStageRejection::DISPOSITION_REJECT, $attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function rework(ProductionOrder $order, ProductionOrderStage $stage, float $quantity, string $reason, array $attributes = []): ProductionStageRejection
    {
        return $this->moveToBucket($order, $stage, $quantity, $reason, ProductionStageRejection::DISPOSITION_REWORK, $attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function scrap(ProductionOrder $order, ProductionOrderStage $stage, float $quantity, string $reason, array $attributes = []): ProductionStageRejection
    {
        return $this->moveToBucket($order, $stage, $quantity, $reason, ProductionStageRejection::DISPOSITION_SCRAP, $attributes);
    }

    /**
     * The rework loop behind `wip.rejections.dispose` (PLAN Phase 10,
     * §10.4): send a reworked lot BACK onto the floor. The quantity
     * leaves the `rework` bucket where the rejection recorded it and
     * lands in `good` at a chosen stage — two linked legs in ONE
     * transaction, the whole lot at once (one rejection row = one
     * decision). A position that no longer holds the lot is refused
     * BEFORE anything is written, so invariants I1/I2 stay true.
     *
     * @param  array<string, mixed>  $attributes  department_id (target
     *                                            team override), reason,
     *                                            notes, user_id
     * @return list<ProductionStageEntry> [out of rework, into good]
     *
     * @throws WipException
     */
    public function sendReworkBack(
        ProductionOrder $order,
        ProductionStageRejection $rejection,
        ProductionOrderStage $targetStage,
        array $attributes = [],
    ): array {
        $this->assertRejectionOfOrder($order, $rejection);

        if ($rejection->disposition !== ProductionStageRejection::DISPOSITION_REWORK) {
            throw new WipException(sprintf(
                'Only a reworked lot can go back onto the floor — this one was recorded as %s.',
                $rejection->disposition,
            ));
        }

        $this->assertStageBelongsToOrder($order, $targetStage);

        $quantity = $this->magnitude($rejection->quantity, 'Sending rework back');
        $reason = $this->nullableTrimmed($attributes['reason'] ?? null) ?? 'Rework passed — back on the floor';
        $notes = $this->nullableTrimmed($attributes['notes'] ?? null);

        $sourceStageId = $this->intOrNull($rejection->production_stage_id);
        $sourceDepartmentId = $this->intOrNull($rejection->department_id);
        $destinationStageId = $this->stageIdOf($targetStage);
        $destinationDepartmentId = $this->departmentOf($targetStage, $attributes);
        $sourceOrderStageId = $this->rejectionOrderStageId($order, $rejection);

        return DB::transaction(function () use ($order, $targetStage, $quantity, $reason, $notes, $sourceStageId, $sourceDepartmentId, $destinationStageId, $destinationDepartmentId, $sourceOrderStageId, $attributes): array {
            // Lock both sides in a deterministic order (same rule as transfer()).
            $pairs = [[$sourceStageId, $sourceDepartmentId], [$destinationStageId, $destinationDepartmentId]];
            usort($pairs, static fn (array $a, array $b): int => [$a[0] ?? -1, $a[1] ?? -1] <=> [$b[0] ?? -1, $b[1] ?? -1]);

            $locks = [];
            foreach ($pairs as [$stageId, $departmentId]) {
                $key = $this->positionKey($stageId, $departmentId);
                $locks[$key] ??= $this->lockBalance($order, $stageId, $departmentId);
            }

            $source = $locks[$this->positionKey($sourceStageId, $sourceDepartmentId)];
            $destination = $locks[$this->positionKey($destinationStageId, $destinationDepartmentId)];

            $available = $this->bucketValue($source, ProductionStageEntry::BUCKET_REWORK);

            if ($available - $quantity < -self::EPSILON) {
                throw new WipException(sprintf(
                    'Cannot send %s back: only %s rework WIP left at %s.',
                    $this->fmt($quantity),
                    $this->fmt($available),
                    $this->positionLabel($order, $sourceStageId, $sourceDepartmentId),
                ));
            }

            // Leg 1 — out of the rework bucket where it was recorded.
            $outbound = $this->writeEntry($order, $sourceStageId, $sourceDepartmentId, $sourceOrderStageId, [
                'type' => ProductionStageEntry::TYPE_REWORK,
                'bucket' => ProductionStageEntry::BUCKET_REWORK,
                'quantity' => -$quantity,
                'reason' => $reason,
                'notes' => $notes,
            ], $attributes);

            $this->applyDelta($source, ProductionStageEntry::BUCKET_REWORK, -$quantity);

            // Leg 2 — into good WIP at the chosen stage, linked to leg 1.
            $inbound = $this->writeEntry($order, $destinationStageId, $destinationDepartmentId, (int) $targetStage->id, [
                'type' => ProductionStageEntry::TYPE_REWORK,
                'bucket' => ProductionStageEntry::BUCKET_GOOD,
                'quantity' => $quantity,
                'related_entry_id' => $outbound->id,
                'reason' => $reason,
                'notes' => $notes,
            ], $attributes);

            $this->applyDelta($destination, ProductionStageEntry::BUCKET_GOOD, $quantity);

            return [$outbound, $inbound];
        });
    }

    /**
     * Confirm a scrap decision behind `wip.rejections.dispose` (§10.4):
     * the lot already left good WIP when it was recorded; confirming takes
     * it OFF the floor for good — one `scrap` leg out of the `scrap`
     * bucket. Conservation holds (Σ entries still equals Σ balances) and
     * the refusal comes before anything is written when the position no
     * longer holds the lot.
     *
     * @param  array<string, mixed>  $attributes  reason, notes, user_id
     * @return list<ProductionStageEntry>
     *
     * @throws WipException
     */
    public function confirmScrap(ProductionOrder $order, ProductionStageRejection $rejection, array $attributes = []): array
    {
        $this->assertRejectionOfOrder($order, $rejection);

        if ($rejection->disposition !== ProductionStageRejection::DISPOSITION_SCRAP) {
            throw new WipException(sprintf(
                'Only a scrapped lot can be confirmed — this one was recorded as %s.',
                $rejection->disposition,
            ));
        }

        $quantity = $this->magnitude($rejection->quantity, 'Confirming scrap');
        $reason = $this->nullableTrimmed($attributes['reason'] ?? null) ?? 'Scrap confirmed — left the floor';
        $notes = $this->nullableTrimmed($attributes['notes'] ?? null);

        $stageId = $this->intOrNull($rejection->production_stage_id);
        $departmentId = $this->intOrNull($rejection->department_id);
        $orderStageId = $this->rejectionOrderStageId($order, $rejection);

        return DB::transaction(function () use ($order, $quantity, $reason, $notes, $stageId, $departmentId, $orderStageId, $attributes): array {
            $balance = $this->lockBalance($order, $stageId, $departmentId);
            $available = $this->bucketValue($balance, ProductionStageEntry::BUCKET_SCRAP);

            if ($available - $quantity < -self::EPSILON) {
                throw new WipException(sprintf(
                    'Cannot confirm %s: only %s scrapped WIP left at %s.',
                    $this->fmt($quantity),
                    $this->fmt($available),
                    $this->positionLabel($order, $stageId, $departmentId),
                ));
            }

            $leg = $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => ProductionStageEntry::TYPE_SCRAP,
                'bucket' => ProductionStageEntry::BUCKET_SCRAP,
                'quantity' => -$quantity,
                'reason' => $reason,
                'notes' => $notes,
            ], $attributes);

            $this->applyDelta($balance, ProductionStageEntry::BUCKET_SCRAP, -$quantity);

            return [$leg];
        });
    }

    /**
     * Output consumes WIP (decision D5): each output bucket draws down the
     * matching bucket across the order, source stage first. A good
     * shortfall is covered by an automatic `inward` top-up stamped
     * {@see EXCESS_REASON} BEFORE the outward leg — doc 11.3's 1000 planned
     * / 1200 good must not go negative — while rejected/rework/scrap only
     * ever draw down what the floor actually recorded (an unrecorded reject
     * simply is not in WIP, so nothing is invented).
     *
     * Returns [] when the order has no WIP rows: the no-op that keeps every
     * Phase 9 test green.
     *
     * @param  array<string, float>  $quantities  good/rejected/rework/scrap
     * @param  array<string, mixed>  $attributes  production_order_stage_id (source), user_id, notes
     * @return list<ProductionStageEntry>
     *
     * @throws WipException
     */
    public function consumeForOutput(ProductionOrder $order, array $quantities, array $attributes = []): array
    {
        $wanted = [];

        foreach (ProductionStageEntry::BUCKETS as $bucket) {
            $quantity = round((float) ($quantities[$bucket] ?? 0), self::PRECISION);

            if ($quantity > 0) {
                $wanted[$bucket] = $quantity;
            }
        }

        if ($wanted === [] || ! $order->hasWip()) {
            return [];
        }

        return DB::transaction(function () use ($order, $wanted, $attributes): array {
            $source = $this->resolveSourceStage($order, $attributes);
            $entries = [];

            foreach ($wanted as $bucket => $quantity) {
                $entries = array_merge(
                    $entries,
                    $this->drawBucket($order, $bucket, $quantity, $source, $attributes),
                );
            }

            return $entries;
        });
    }

    /**
     * Sweep whatever is left on the floor when the order leaves the floor
     * for good: one `outward` leg per non-empty bucket, stamped with the
     * given reason ("Order completed" / "Order cancelled").
     *
     * No-op ([]) when the order never put a batch on the floor.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<ProductionStageEntry>
     */
    public function closeOnCompletion(ProductionOrder $order, string $reason, array $attributes = []): array
    {
        if (trim($reason) === '') {
            throw new WipException('Closing WIP needs a reason.');
        }

        if (! $order->hasWip()) {
            return [];
        }

        return DB::transaction(function () use ($order, $reason, $attributes): array {
            $entries = [];
            $rows = ProductionStageBalance::query()
                ->where('production_order_id', $order->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $balance) {
                foreach (ProductionStageEntry::BUCKETS as $bucket) {
                    $quantity = $this->bucketValue($balance, $bucket);

                    if ($quantity <= self::EPSILON) {
                        continue;
                    }

                    $this->applyDelta($balance, $bucket, -$quantity);

                    $entries[] = $this->writeEntry(
                        $order,
                        $balance->production_stage_id !== null ? (int) $balance->production_stage_id : null,
                        $balance->department_id !== null ? (int) $balance->department_id : null,
                        null,
                        [
                            'type' => ProductionStageEntry::TYPE_OUTWARD,
                            'bucket' => $bucket,
                            'quantity' => -$quantity,
                            'reason' => $reason,
                            'notes' => $attributes['notes'] ?? null,
                        ],
                        $attributes,
                    );
                }
            }

            return $entries;
        });
    }

    // ============================================================ reading

    /**
     * The order's balance rows in stage order — what the WIP board shows
     * for one order.
     *
     * @return Collection<int, ProductionStageBalance>
     */
    public function stageBalances(ProductionOrder $order): Collection
    {
        $sorts = $this->stageSortMap($order);

        return ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->sort(function (ProductionStageBalance $a, ProductionStageBalance $b) use ($sorts): int {
                return [$this->sortOf($sorts, $a), $a->id] <=> [$this->sortOf($sorts, $b), $b->id];
            })
            ->values();
    }

    /**
     * One row per ORDER stage (the equation `good = entered − moved out −
     * output − rejected − scrapped` is the ledger sum, shown next to it),
     * with the four buckets summed across departments.
     *
     * @return list<array<string, mixed>>
     */
    public function stageSummary(ProductionOrder $order): array
    {
        $balances = $this->stageBalances($order);
        $byStage = [];

        foreach ($balances as $balance) {
            $key = $balance->production_stage_id ?? 'default';
            $byStage[$key] ??= [
                'production_stage_id' => $balance->production_stage_id,
                'good' => 0.0,
                'rework' => 0.0,
                'rejected' => 0.0,
                'scrap' => 0.0,
                'positions' => 0,
            ];

            $byStage[$key]['good'] = round($byStage[$key]['good'] + (float) $balance->good_quantity, self::PRECISION);
            $byStage[$key]['rework'] = round($byStage[$key]['rework'] + (float) $balance->rework_quantity, self::PRECISION);
            $byStage[$key]['rejected'] = round($byStage[$key]['rejected'] + (float) $balance->rejected_quantity, self::PRECISION);
            $byStage[$key]['scrap'] = round($byStage[$key]['scrap'] + (float) $balance->scrap_quantity, self::PRECISION);
            $byStage[$key]['positions']++;
        }

        $rows = [];

        foreach ($order->stages()->orderBy('sort_order')->orderBy('id')->get() as $stage) {
            $key = $stage->production_stage_id ?? 'default';
            $summary = $byStage[$key] ?? null;

            $rows[] = [
                'production_order_stage_id' => (int) $stage->id,
                'production_stage_id' => $stage->production_stage_id,
                'name' => (string) $stage->name,
                'sort_order' => (int) $stage->sort_order,
                'status' => (string) $stage->status,
                'department_id' => $stage->department_id !== null ? (int) $stage->department_id : null,
                'good' => $summary['good'] ?? 0.0,
                'rework' => $summary['rework'] ?? 0.0,
                'rejected' => $summary['rejected'] ?? 0.0,
                'scrap' => $summary['scrap'] ?? 0.0,
                'positions' => $summary['positions'] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Company-wide rollup per department — the WIP board's "where is the
     * unfinished cloth right now?" rows (department stays its own
     * dimension, doc 12.2).
     *
     * @return list<array<string, mixed>>
     */
    public function departmentSummary(int $companyId): array
    {
        $rows = ProductionStageBalance::query()
            ->where('company_id', $companyId)
            ->get()
            ->groupBy(static fn (ProductionStageBalance $balance): string => (string) $balance->department_id)
            ->map(static function (Collection $balances, string $key): array {
                $departmentId = $key === '' || $key === 'null' ? null : (int) $key;

                return [
                    'department_id' => $departmentId,
                    'good' => round((float) $balances->sum('good_quantity'), WipPostingService::PRECISION),
                    'rework' => round((float) $balances->sum('rework_quantity'), WipPostingService::PRECISION),
                    'rejected' => round((float) $balances->sum('rejected_quantity'), WipPostingService::PRECISION),
                    'scrap' => round((float) $balances->sum('scrap_quantity'), WipPostingService::PRECISION),
                    'orders' => (int) $balances->pluck('production_order_id')->unique()->count(),
                    'positions' => $balances->count(),
                ];
            })
            ->values()
            ->all();

        usort($rows, static fn (array $a, array $b): int => [$b['good'] + $b['rework'] + $b['rejected'] + $b['scrap']] <=> [$a['good'] + $a['rework'] + $a['rejected'] + $a['scrap']]);

        return $rows;
    }

    /**
     * Days the material has been sitting: since the EARLIEST ledger row at
     * a position that still holds something (0 when the floor is clear).
     * Pass a stage to ask about that stage only.
     */
    public function ageingDays(ProductionOrder $order, ?ProductionOrderStage $stage = null): int
    {
        $heldPositions = ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->when($stage !== null, function ($query) use ($stage) {
                $stageId = $this->stageIdOf($stage);

                return $stageId === null
                    ? $query->whereNull('production_stage_id')
                    : $query->where('production_stage_id', $stageId);
            })
            ->get()
            ->filter(static fn (ProductionStageBalance $balance): bool => $balance->totalQuantity() > self::EPSILON);

        if ($heldPositions->isEmpty()) {
            return 0;
        }

        $oldest = null;

        foreach ($heldPositions as $balance) {
            $query = ProductionStageEntry::query()
                ->where('production_order_id', $order->id)
                ->where('production_stage_id', $balance->production_stage_id)
                ->where('department_id', $balance->department_id);

            $createdAt = $query->min('created_at');

            if ($createdAt !== null && ($oldest === null || $createdAt < $oldest)) {
                $oldest = $createdAt;
            }
        }

        if ($oldest === null) {
            return 0;
        }

        return max(0, Carbon::parse($oldest)->copy()->startOfDay()->diffInDays(now()->startOfDay(), true));
    }

    /**
     * Every place where a derived balance disagrees with the ledger —
     * invariants I1 (per-bucket sum), I2 (paired transfer legs, no
     * negative bucket) and I3 (order-level conservation).
     *
     * @return array<int, string>
     */
    public function violations(): array
    {
        return array_merge(
            $this->ledgerViolations(),
            $this->transferPairViolations(),
            $this->conservationViolations(),
        );
    }

    /** Throw when any WIP invariant is breached (tests + maintenance). */
    public function assertInvariants(): void
    {
        $violations = $this->violations();

        if ($violations !== []) {
            throw new WipException('WIP invariant breached: '.implode(' | ', $violations));
        }
    }

    // ========================================================= internals

    /**
     * Shared body of reject()/rework()/scrap(): good → target bucket as
     * two linked legs, plus the rejection row that names the reason.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws WipException
     */
    private function moveToBucket(
        ProductionOrder $order,
        ProductionOrderStage $stage,
        float $quantity,
        string $reason,
        string $disposition,
        array $attributes,
    ): ProductionStageRejection {
        $quantity = $this->magnitude($quantity, 'Recording a rejected lot');

        if (trim($reason) === '') {
            throw new WipException('A rejection, rework or scrap decision needs a reason.');
        }

        if (! in_array($disposition, ProductionStageRejection::DISPOSITIONS, true)) {
            throw new WipException("Unknown disposition '{$disposition}'.");
        }

        $this->assertStageBelongsToOrder($order, $stage);

        $stageId = $this->stageIdOf($stage);
        $departmentId = $this->departmentOf($stage, $attributes);
        $orderStageId = (int) $stage->id;

        $targetBucket = match ($disposition) {
            ProductionStageRejection::DISPOSITION_REJECT => ProductionStageEntry::BUCKET_REJECTED,
            ProductionStageRejection::DISPOSITION_REWORK => ProductionStageEntry::BUCKET_REWORK,
            default => ProductionStageEntry::BUCKET_SCRAP,
        };

        return DB::transaction(function () use ($order, $stageId, $departmentId, $orderStageId, $quantity, $reason, $disposition, $targetBucket, $attributes): ProductionStageRejection {
            $balance = $this->lockBalance($order, $stageId, $departmentId);
            $available = $this->bucketValue($balance, ProductionStageEntry::BUCKET_GOOD);

            if ($available - $quantity < -self::EPSILON) {
                throw new WipException(sprintf(
                    'Cannot record %s as %s: only %s good WIP left at %s.',
                    $this->fmt($quantity),
                    str_replace('_', ' ', $disposition),
                    $this->fmt($available),
                    $this->positionLabel($order, $stageId, $departmentId),
                ));
            }

            // Leg 1 — out of good.
            $outbound = $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => $disposition,
                'bucket' => ProductionStageEntry::BUCKET_GOOD,
                'quantity' => -$quantity,
                'reason' => $reason,
                'notes' => $attributes['notes'] ?? null,
            ], $attributes);

            $this->applyDelta($balance, ProductionStageEntry::BUCKET_GOOD, -$quantity);

            // Leg 2 — into the disposition's own bucket, linked to leg 1.
            $inbound = $this->writeEntry($order, $stageId, $departmentId, $orderStageId, [
                'type' => $disposition,
                'bucket' => $targetBucket,
                'quantity' => $quantity,
                'related_entry_id' => $outbound->id,
                'reason' => $reason,
                'notes' => $attributes['notes'] ?? null,
            ], $attributes);

            $this->applyDelta($balance, $targetBucket, $quantity);

            return ProductionStageRejection::create([
                'company_id' => (int) $order->company_id,
                'production_order_id' => (int) $order->id,
                'production_stage_id' => $stageId,
                'department_id' => $departmentId,
                'entry_id' => $outbound->id,
                'disposition' => $disposition,
                'quantity' => $quantity,
                'unit_id' => (int) $order->stock_unit_id,
                'reason' => $reason,
                'inspection_id' => $this->intOrNull($attributes['inspection_id'] ?? null),
                'detected_by' => $this->intOrNull($attributes['detected_by'] ?? $attributes['user_id'] ?? null),
                'decided_by' => $this->intOrNull($attributes['user_id'] ?? null),
                'decided_at' => now(),
                'notes' => $this->nullableTrimmed($attributes['notes'] ?? null),
            ]);
        });
    }

    /**
     * One bucket's draw-down for recordOutput (D5).
     *
     * @param  array<string, mixed>  $attributes
     * @return list<ProductionStageEntry>
     *
     * @throws WipException
     */
    private function drawBucket(ProductionOrder $order, string $bucket, float $quantity, ?ProductionOrderStage $source, array $attributes): array
    {
        $entries = [];
        $remaining = $quantity;

        $sourceStageId = $source !== null ? $this->stageIdOf($source) : null;
        $sourceDepartmentId = $source !== null && $source->department_id !== null ? (int) $source->department_id : null;
        $sourceKey = $this->positionKey($sourceStageId, $sourceDepartmentId);
        $sorts = $this->stageSortMap($order);

        $rows = ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->filter(static fn (ProductionStageBalance $balance): bool => $balance->{"{$bucket}_quantity"} > self::EPSILON)
            ->sort(function (ProductionStageBalance $a, ProductionStageBalance $b) use ($sourceKey, $sorts): int {
                // Source stage first (D5: "the chosen source stage"), then the
                // newest stage holding the bucket — material nearer the end of
                // the route leaves first.
                $aSource = $this->positionKey($a->production_stage_id, $a->department_id) === $sourceKey ? 0 : 1;
                $bSource = $this->positionKey($b->production_stage_id, $b->department_id) === $sourceKey ? 0 : 1;

                return [$aSource, -$this->sortOf($sorts, $a), $a->id]
                    <=> [$bSource, -$this->sortOf($sorts, $b), $b->id];
            })
            ->values();

        foreach ($rows as $balance) {
            if ($remaining <= self::EPSILON) {
                break;
            }

            $available = $this->bucketValue($balance, $bucket);
            $draw = min($available, $remaining);

            if ($draw <= self::EPSILON) {
                continue;
            }

            $this->applyDelta($balance, $bucket, -$draw);

            $entries[] = $this->writeEntry(
                $order,
                $balance->production_stage_id !== null ? (int) $balance->production_stage_id : null,
                $balance->department_id !== null ? (int) $balance->department_id : null,
                null,
                [
                    'type' => ProductionStageEntry::TYPE_OUTWARD,
                    'bucket' => $bucket,
                    'quantity' => -$draw,
                    'reason' => 'Production output received',
                    'notes' => $attributes['notes'] ?? null,
                ],
                $attributes,
            );

            $remaining = round($remaining - $draw, self::PRECISION);
        }

        if ($remaining <= self::EPSILON) {
            return $entries;
        }

        // Only GOOD output may invent stock, and only when the whole order
        // cannot cover it: doc 11.3's authorised excess (1000 → 1200).
        if ($bucket !== ProductionStageEntry::BUCKET_GOOD) {
            return $entries;
        }

        $stageId = $sourceStageId;
        $departmentId = $source?->department_id !== null ? (int) $source->department_id : null;

        $existingAtSource = ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->first(static fn (ProductionStageBalance $balance): bool => $stageId === null
                ? $balance->production_stage_id === null
                : (int) $balance->production_stage_id === $stageId);

        if ($existingAtSource !== null) {
            $stageId = $existingAtSource->production_stage_id !== null ? (int) $existingAtSource->production_stage_id : null;
            $departmentId = $existingAtSource->department_id !== null ? (int) $existingAtSource->department_id : null;
        }

        $balance = $this->lockBalance($order, $stageId, $departmentId);
        $this->applyDelta($balance, ProductionStageEntry::BUCKET_GOOD, $remaining);

        $entries[] = $this->writeEntry($order, $stageId, $departmentId, $source?->id !== null ? (int) $source->id : null, [
            'type' => ProductionStageEntry::TYPE_INWARD,
            'bucket' => ProductionStageEntry::BUCKET_GOOD,
            'quantity' => $remaining,
            'reason' => self::EXCESS_REASON,
            'notes' => 'Automatic top-up so authorised excess output (doc 11.3) can never drive WIP negative.',
        ], $attributes);

        // ...and draw it straight back out for the output that asked for it.
        $this->applyDelta($balance, ProductionStageEntry::BUCKET_GOOD, -$remaining);

        $entries[] = $this->writeEntry($order, $stageId, $departmentId, $source?->id !== null ? (int) $source->id : null, [
            'type' => ProductionStageEntry::TYPE_OUTWARD,
            'bucket' => ProductionStageEntry::BUCKET_GOOD,
            'quantity' => -$remaining,
            'reason' => 'Production output received',
            'notes' => $attributes['notes'] ?? null,
        ], $attributes);

        return $entries;
    }

    /**
     * Where output draws from: the explicit order stage when given, else
     * the LAST stage that still holds good WIP (decision D5), else the
     * order's last stage row.
     */
    private function resolveSourceStage(ProductionOrder $order, array $attributes): ?ProductionOrderStage
    {
        $requested = $this->intOrNull($attributes['production_order_stage_id'] ?? null);

        if ($requested !== null) {
            return ProductionOrderStage::query()
                ->where('id', $requested)
                ->where('production_order_id', $order->id)
                ->first();
        }

        $stages = $order->stages()->orderBy('sort_order')->orderBy('id')->get();

        if ($stages->isEmpty()) {
            return null;
        }

        $holdingGood = ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->where('good_quantity', '>', self::EPSILON)
            ->pluck('production_stage_id')
            ->filter(fn ($stageId) => $stageId !== null)
            ->all();

        foreach ($stages->reverse() as $stage) {
            if (in_array($stage->production_stage_id, $holdingGood, true)) {
                return $stage;
            }
        }

        return $stages->last();
    }

    /**
     * I1 — every balance row equals the sum of its ledger rows per bucket,
     * no bucket is negative, and no ledger position is missing its
     * derived row.
     *
     * @return array<int, string>
     */
    private function ledgerViolations(): array
    {
        $violations = [];

        $sums = [];

        foreach (ProductionStageEntry::query()->get() as $entry) {
            $key = sprintf(
                '%d|%d|%s|%s',
                $entry->company_id,
                $entry->production_order_id,
                $entry->production_stage_id ?? 'x',
                $entry->department_id ?? 'x',
            );

            $sums[$key][$entry->bucket] = round(($sums[$key][$entry->bucket] ?? 0) + (float) $entry->quantity, self::PRECISION);
            $sums[$key]['_seen'] = true;
        }

        foreach (ProductionStageBalance::query()->get() as $balance) {
            $key = sprintf(
                '%d|%d|%s|%s',
                $balance->company_id,
                $balance->production_order_id,
                $balance->production_stage_id ?? 'x',
                $balance->department_id ?? 'x',
            );

            foreach (ProductionStageEntry::BUCKETS as $bucket) {
                $expected = round($sums[$key][$bucket] ?? 0, self::PRECISION);
                $actual = round((float) $balance->{"{$bucket}_quantity"}, self::PRECISION);

                if ($actual < 0) {
                    $violations[] = sprintf('balance#%d %s bucket is negative (%s)', $balance->id, $bucket, $this->fmt($actual));
                }

                if (abs($actual - $expected) >= 0.000001) {
                    $violations[] = sprintf(
                        'balance#%d %s %s ≠ ledger %s (order %d, stage %s, dept %s)',
                        $balance->id,
                        $bucket,
                        $this->fmt($actual),
                        $this->fmt($expected),
                        $balance->production_order_id,
                        $balance->production_stage_id ?? 'x',
                        $balance->department_id ?? 'x',
                    );
                }

                unset($sums[$key][$bucket]);
            }
        }

        // A ledger position with no derived row is a violation too.
        foreach ($sums as $key => $buckets) {
            $left = array_filter($buckets, static fn ($value, $name): bool => $name !== '_seen' && abs((float) $value) >= 0.000001, ARRAY_FILTER_USE_BOTH);

            if ($left !== []) {
                $violations[] = "ledger position {$key} has no balance row (".implode(', ', array_keys($left)).')';
            }
        }

        return $violations;
    }

    /**
     * I2 — every transfer header carries exactly two legs of equal
     * magnitude and opposite sign.
     *
     * @return array<int, string>
     */
    private function transferPairViolations(): array
    {
        $violations = [];

        $legs = ProductionStageEntry::query()
            ->whereNotNull('transfer_id')
            ->get()
            ->groupBy(static fn (ProductionStageEntry $entry): int => (int) $entry->transfer_id);

        foreach ($legs as $transferId => $rows) {
            if ($rows->count() !== 2) {
                $violations[] = "transfer#{$transferId} has {$rows->count()} leg(s), expected exactly 2";

                continue;
            }

            $first = $rows->values();
            $a = (float) $first[0]->quantity;
            $b = (float) $first[1]->quantity;

            if (abs($a + $b) >= 0.000001 || abs(abs($a) - abs($b)) >= 0.000001) {
                $violations[] = sprintf('transfer#%d legs are %s and %s — equal magnitude, opposite sign required', $transferId, $this->fmt($a), $this->fmt($b));
            }

            if ($first[0]->bucket !== $first[1]->bucket) {
                $violations[] = "transfer#{$transferId} legs disagree on bucket ({$first[0]->bucket} vs {$first[1]->bucket})";
            }
        }

        return $violations;
    }

    /**
     * I3 — per order: everything that entered equals everything still on
     * the floor plus everything that left (the plan's `Σ inward == Σ
     * balance + Σ outward + Σ moved` equation, roll-up of I1).
     *
     * @return array<int, string>
     */
    private function conservationViolations(): array
    {
        $violations = [];

        $entries = ProductionStageEntry::query()->get();

        foreach ($entries->groupBy(static fn (ProductionStageEntry $entry): int => (int) $entry->production_order_id) as $orderId => $rows) {
            $inward = round((float) $rows->filter(static fn (ProductionStageEntry $entry): bool => $entry->quantity > 0)->sum('quantity'), self::PRECISION);
            $outward = round(abs((float) $rows->filter(static fn (ProductionStageEntry $entry): bool => $entry->quantity < 0)->sum('quantity')), self::PRECISION);
            $onFloor = round((float) ProductionStageBalance::query()
                ->where('production_order_id', $orderId)
                ->get()
                ->sum(static fn (ProductionStageBalance $balance): float => $balance->totalQuantity()), self::PRECISION);

            if (abs($inward - $onFloor - $outward) >= 0.000001) {
                $violations[] = sprintf(
                    'order %d conservation broken: entered %s ≠ on floor %s + left %s',
                    $orderId,
                    $this->fmt($inward),
                    $this->fmt($onFloor),
                    $this->fmt($outward),
                );
            }
        }

        return $violations;
    }

    /**
     * Fetch (and lock) the derived row for one position, creating it when
     * it does not exist yet — SELECT-then-INSERT inside the transaction,
     * because NULL stage/department are DISTINCT in a MySQL unique index.
     *
     * @throws WipException
     */
    private function lockBalance(ProductionOrder $order, ?int $stageId, ?int $departmentId): ProductionStageBalance
    {
        $existing = ProductionStageBalance::query()
            ->where('company_id', $order->company_id)
            ->where('production_order_id', $order->id)
            ->when($stageId === null, fn ($query) => $query->whereNull('production_stage_id'), fn ($query) => $query->where('production_stage_id', $stageId))
            ->when($departmentId === null, fn ($query) => $query->whereNull('department_id'), fn ($query) => $query->where('department_id', $departmentId))
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return ProductionStageBalance::create([
            'company_id' => (int) $order->company_id,
            'production_order_id' => (int) $order->id,
            'production_stage_id' => $stageId,
            'department_id' => $departmentId,
            'good_quantity' => 0,
            'rework_quantity' => 0,
            'rejected_quantity' => 0,
            'scrap_quantity' => 0,
            'unit_id' => (int) $order->stock_unit_id,
        ]);
    }

    /** All balance rows of an order at one (possibly NULL) stage. */
    private function positionsAtStage(ProductionOrder $order, ?int $stageId): Collection
    {
        return ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->when($stageId === null, fn ($query) => $query->whereNull('production_stage_id'), fn ($query) => $query->where('production_stage_id', $stageId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Add a signed delta to one bucket of a balance row — the ONLY way a
     * balance ever changes (I4). Refuses BEFORE writing when the bucket
     * would go negative.
     *
     * @throws WipException
     */
    private function applyDelta(ProductionStageBalance $balance, string $bucket, float $delta): void
    {
        $column = "{$bucket}_quantity";
        $after = round((float) $balance->{$column} + $delta, self::PRECISION);

        if ($after < 0) {
            throw new WipException(sprintf(
                'Refused: the %s bucket at that position would go negative (%s − %s).',
                $bucket,
                $this->fmt((float) $balance->{$column}),
                $this->fmt(abs($delta)),
            ));
        }

        $balance->forceFill([$column => $after])->save();
    }

    private function bucketValue(ProductionStageBalance $balance, string $bucket): float
    {
        return round((float) $balance->{"{$bucket}_quantity"}, self::PRECISION);
    }

    /**
     * Append one immutable ledger row.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $attributes
     */
    private function writeEntry(ProductionOrder $order, ?int $stageId, ?int $departmentId, ?int $orderStageId, array $data, array $attributes): ProductionStageEntry
    {
        return ProductionStageEntry::create([
            'company_id' => (int) $order->company_id,
            'production_order_id' => (int) $order->id,
            'production_order_stage_id' => $orderStageId,
            'production_stage_id' => $stageId,
            'department_id' => $departmentId,
            'type' => $data['type'],
            'bucket' => $data['bucket'],
            'quantity' => round((float) $data['quantity'], self::PRECISION),
            'unit_id' => (int) $order->stock_unit_id,
            'godown_id' => $this->intOrNull($attributes['godown_id'] ?? null),
            'location_id' => $this->intOrNull($attributes['location_id'] ?? null),
            'package_id' => $this->intOrNull($attributes['package_id'] ?? null),
            'transfer_id' => $this->intOrNull($data['transfer_id'] ?? null),
            'related_entry_id' => $this->intOrNull($data['related_entry_id'] ?? null),
            'reference' => $this->nullableTrimmed($attributes['reference'] ?? null) ?? $order->order_number,
            'reason' => $this->nullableTrimmed($data['reason'] ?? null),
            'recorded_by' => $this->intOrNull($attributes['user_id'] ?? null),
            'recorded_at' => now(),
            'notes' => $this->nullableTrimmed($data['notes'] ?? null),
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function assertStageBelongsToOrder(ProductionOrder $order, ProductionOrderStage $stage): void
    {
        if ((int) $stage->production_order_id !== (int) $order->id) {
            throw new WipException('That stage row belongs to a different production order.');
        }
    }

    private function assertRejectionOfOrder(ProductionOrder $order, ProductionStageRejection $rejection): void
    {
        if ((int) $rejection->production_order_id !== (int) $order->id) {
            throw new WipException('That rejection belongs to a different production order.');
        }
    }

    /**
     * The order-stage row a rejection was recorded against — a back-link
     * only (the rejection stores the production stage, not the order row).
     */
    private function rejectionOrderStageId(ProductionOrder $order, ProductionStageRejection $rejection): ?int
    {
        $stageId = $this->intOrNull($rejection->production_stage_id);
        $query = $order->stages();

        if ($stageId === null) {
            $query->whereNull('production_stage_id');
        } else {
            $query->where('production_stage_id', $stageId);
        }

        return $this->intOrNull($query->orderBy('id')->value('id'));
    }

    private function stageIdOf(ProductionOrderStage $stage): ?int
    {
        return $stage->production_stage_id !== null ? (int) $stage->production_stage_id : null;
    }

    /**
     * Department for a position: an explicit attribute wins, else the
     * stage's snapshotted responsible team (doc 12.2).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function departmentOf(ProductionOrderStage $stage, array $attributes, string $key = 'department_id'): ?int
    {
        if (array_key_exists($key, $attributes)) {
            return $this->intOrNull($attributes[$key]);
        }

        return $stage->department_id !== null ? (int) $stage->department_id : null;
    }

    /** @param  array<string, mixed>  $attributes */
    private function orderStageIdFor(ProductionOrderStage $stage, array $attributes, string $key): ?int
    {
        $explicit = $this->intOrNull($attributes[$key] ?? null);

        return $explicit ?? (int) $stage->id;
    }

    /** @return array<string, int>  stage id (or '' for NULL) => sort_order */
    private function stageSortMap(ProductionOrder $order): array
    {
        $map = [];

        foreach ($order->stages()->orderBy('sort_order')->orderBy('id')->get() as $stage) {
            $map[$stage->production_stage_id ?? ''] = (int) $stage->sort_order;
        }

        return $map;
    }

    /** @param  array<string, int>  $sorts */
    private function sortOf(array $sorts, ProductionStageBalance $balance): int
    {
        return $sorts[$balance->production_stage_id ?? ''] ?? 0;
    }

    private function positionKey(?int $stageId, ?int $departmentId): string
    {
        return ($stageId ?? 'x').':'.($departmentId ?? 'x');
    }

    private function positionLabel(ProductionOrder $order, ?int $stageId, ?int $departmentId): string
    {
        $stageName = $stageId === null
            ? 'Production (default stage)'
            : ProductionStage::query()->whereKey($stageId)->value('name') ?? "stage #{$stageId}";

        if ($departmentId === null) {
            return $stageName;
        }

        $departmentName = Department::query()->whereKey($departmentId)->value('name');

        return $departmentName === null ? $stageName : "{$stageName} / {$departmentName}";
    }

    /** Positive magnitude validator. */
    private function magnitude(mixed $value, string $action): float
    {
        $quantity = round((float) ($value ?? 0), self::PRECISION);

        if ($quantity <= 0) {
            throw new WipException("{$action} needs a quantity greater than zero.");
        }

        return $quantity;
    }

    private function intOrNull(mixed $value): ?int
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
