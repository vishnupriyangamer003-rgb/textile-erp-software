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

namespace App\Support\Production;

use App\Models\Godown;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderSalesOrderLink;
use App\Models\ProductionOutput;
use App\Models\ProductionOutputAllocation;
use App\Models\ProductionStageEntry;
use App\Models\SalesProductionRequirement;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Wip\WipPostingService;
use Illuminate\Support\Facades\DB;

/**
 * Output receipt + allocation (PLAN Phase 9, doc 11.3/11.5).
 *
 * Only good output posts an `inward` finished-goods movement (single writer:
 * StockPostingService). For order-based orders the good quantity is then
 * allocated to linked sales lines first, claim by claim, and whatever is
 * left stays balance stock - the preview identity
 *
 *     good received == allocated + balance
 *
 * (1000 ordered / 1200 good -> 1000 allocated + 200 balance) falls out of
 * the arithmetic; nothing is ever allocated beyond a link's claim.
 *
 * Allocating to a line also fulfils its bound SalesProductionRequirement
 * (linked_to_production -> fulfilled once the shortfall is covered).
 */
class ProductionOutputService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
        private readonly WipPostingService $wip,
    ) {}

    /**
     * Receive output (good/rejected/rework/scrap), roll it up onto the
     * order, and allocate good output to linked sales lines.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProductionException
     */
    public function recordOutput(ProductionOrder $order, array $data, User $actor): ProductionOutput
    {
        return DB::transaction(function () use ($order, $data, $actor): ProductionOutput {
            $locked = ProductionOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new ProductionException('Production order no longer exists.');
            }

            if (! $locked->isInProgress()) {
                throw new ProductionException(
                    "Production order {$locked->order_number} must be in progress to record output.",
                );
            }

            $good = $this->qty($data['good_quantity'] ?? 0, 'Good');
            $rejected = $this->qty($data['rejected_quantity'] ?? 0, 'Rejected');
            $rework = $this->qty($data['rework_quantity'] ?? 0, 'Rework');
            $scrap = $this->qty($data['scrap_quantity'] ?? 0, 'Scrap');

            if (round($good + $rejected + $rework + $scrap, self::PRECISION) <= 0) {
                throw new ProductionException(
                    'Record at least one quantity greater than zero (good, rejected, rework or scrap).',
                );
            }

            $godownId = (int) ($data['godown_id'] ?? 0);

            if ($godownId <= 0) {
                throw new ProductionException('A finished-goods godown is required to receive output.');
            }

            if (Godown::query()->whereKey($godownId)->where('company_id', (int) $locked->company_id)->doesntExist()) {
                throw new ProductionException('Selected finished-goods godown does not exist in this company.');
            }

            $locationId = ($data['location_id'] ?? null) !== null && $data['location_id'] !== '' && (int) $data['location_id'] > 0
                ? (int) $data['location_id']
                : null;

            $movement = null;

            if ($good > 0) {
                try {
                    $movement = $this->stockPosting->receive([
                        'company_id' => (int) $locked->company_id,
                        'product_id' => $locked->product_id,
                        'product_variant_id' => $locked->product_variant_id,
                        'godown_id' => $godownId,
                        'location_id' => $locationId,
                        'department_id' => $locked->department_id,
                        'quantity' => $good,
                        'reference' => $locked->order_number,
                        'note' => $this->nullableTrimmed($data['notes'] ?? null),
                        'user_id' => $actor->id,
                    ]);
                } catch (InventoryException $e) {
                    throw new ProductionException($e->getMessage());
                }
            }

            $output = ProductionOutput::create([
                'company_id' => (int) $locked->company_id,
                'production_order_id' => $locked->id,
                'product_id' => $locked->product_id,
                'product_variant_id' => $locked->product_variant_id,
                'stock_unit_id' => $locked->stock_unit_id,
                'good_quantity' => $good,
                'rejected_quantity' => $rejected,
                'rework_quantity' => $rework,
                'scrap_quantity' => $scrap,
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'department_id' => $locked->department_id,
                'stock_movement_id' => $movement?->id,
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
            ]);

            $locked->forceFill([
                'received_good_quantity' => round((float) $locked->received_good_quantity + $good, self::PRECISION),
                'received_rejected_quantity' => round((float) $locked->received_rejected_quantity + $rejected, self::PRECISION),
                'received_rework_quantity' => round((float) $locked->received_rework_quantity + $rework, self::PRECISION),
                'received_scrap_quantity' => round((float) $locked->received_scrap_quantity + $scrap, self::PRECISION),
            ])->save();

            // PLAN Phase 10, decision D5: the output draws the batch down
            // off the floor; authorised excess (doc 11.3) is topped up with
            // a visible "Excess production above plan" entry first, so WIP
            // can never go negative. No-op when the order has no WIP rows.
            $this->wip->consumeForOutput($locked, [
                ProductionStageEntry::BUCKET_GOOD => $good,
                ProductionStageEntry::BUCKET_REJECTED => $rejected,
                ProductionStageEntry::BUCKET_REWORK => $rework,
                ProductionStageEntry::BUCKET_SCRAP => $scrap,
            ], [
                'production_order_stage_id' => $data['production_order_stage_id'] ?? null,
                'user_id' => $actor->id,
                'reference' => $locked->order_number,
            ]);

            if ($locked->method === ProductionOrder::METHOD_ORDER_BASED && $good > 0) {
                $this->allocateGoodOutput($locked, $output, $actor);
            }

            return $output->load('allocations');
        });
    }

    /**
     * `output = allocated + balance` preview for the UI (PLAN 9 clarity
     * requirement: explicit consumed / balance previews).
     *
     * @return array{
     *     method: string,
     *     good_received: float,
     *     allocated: float,
     *     balance: float,
     *     links: array<int, array<string, mixed>>,
     * }
     */
    public function allocationPreview(ProductionOrder $order): array
    {
        $links = $order->links()
            ->with(['salesOrder:id,so_number', 'salesOrderItem:id,sales_order_id,line_no'])
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductionOrderSalesOrderLink $link): array => [
                'link_id' => $link->id,
                'sales_order_id' => $link->sales_order_id,
                'so_number' => $link->salesOrder?->so_number,
                'sales_order_item_id' => $link->sales_order_item_id,
                'line_no' => $link->salesOrderItem?->line_no,
                'linked_quantity' => round((float) $link->linked_quantity, self::PRECISION),
                'allocated_quantity' => round((float) $link->allocated_quantity, self::PRECISION),
                'remaining_quantity' => $link->remainingQuantity(),
            ])
            ->values()
            ->all();

        $allocated = $order->allocatedQuantity();
        $good = round((float) $order->received_good_quantity, self::PRECISION);

        return [
            'method' => $order->method,
            'good_received' => $good,
            'allocated' => $allocated,
            'balance' => round(max(0.0, $good - $allocated), self::PRECISION),
            'links' => $links,
        ];
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Allocate the unallocated good pool across links, claim by claim
     * (link order = creation order), then fulfil bound requirements.
     */
    private function allocateGoodOutput(ProductionOrder $order, ProductionOutput $output, User $actor): void
    {
        $pool = round((float) $order->received_good_quantity - $order->allocatedQuantity(), self::PRECISION);

        if ($pool <= 0) {
            return;
        }

        $links = ProductionOrderSalesOrderLink::query()
            ->where('production_order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($links as $link) {
            if ($pool <= 0) {
                break;
            }

            $claim = $link->remainingQuantity();

            if ($claim <= 0) {
                continue;
            }

            $allocation = round(min($claim, $pool), self::PRECISION);

            ProductionOutputAllocation::create([
                'company_id' => (int) $order->company_id,
                'production_order_id' => $order->id,
                'production_output_id' => $output->id,
                'sales_order_id' => $link->sales_order_id,
                'sales_order_item_id' => $link->sales_order_item_id,
                'product_id' => $link->product_id,
                'product_variant_id' => $link->product_variant_id,
                'stock_unit_id' => $order->stock_unit_id,
                'allocated_quantity' => $allocation,
                'allocated_by' => $actor->id,
                'allocated_at' => now(),
                'notes' => null,
            ]);

            $link->forceFill([
                'allocated_quantity' => round((float) $link->allocated_quantity + $allocation, self::PRECISION),
            ])->save();

            $this->fulfilRequirements($order, $link, $allocation);

            $pool = round($pool - $allocation, self::PRECISION);
        }
    }

    /**
     * Spread an allocation across the order's linked production
     * requirements for that sales line: fulfilled_quantity grows, and the
     * requirement flips to `fulfilled` once its shortfall is covered.
     */
    private function fulfilRequirements(ProductionOrder $order, ProductionOrderSalesOrderLink $link, float $quantity): void
    {
        $left = $quantity;

        if ($left <= 0) {
            return;
        }

        $requirements = SalesProductionRequirement::query()
            ->where('production_order_id', $order->id)
            ->where('sales_order_item_id', $link->sales_order_item_id)
            ->where('status', SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($requirements as $requirement) {
            if ($left <= 0) {
                break;
            }

            $take = round(min($requirement->remainingShortfall(), $left), self::PRECISION);

            if ($take <= 0) {
                continue;
            }

            $fulfilled = round((float) $requirement->fulfilled_quantity + $take, self::PRECISION);
            $remaining = round((float) $requirement->shortfall_quantity - $fulfilled, self::PRECISION);

            $requirement->forceFill([
                'fulfilled_quantity' => $fulfilled,
                'status' => $remaining <= 0
                    ? SalesProductionRequirement::STATUS_FULFILLED
                    : SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
            ])->save();

            $left = round($left - $take, self::PRECISION);
        }
    }

    /**
     * @throws ProductionException
     */
    private function qty(mixed $value, string $label): float
    {
        $quantity = round((float) ($value ?? 0), self::PRECISION);

        if ($quantity < 0) {
            throw new ProductionException("{$label} quantity cannot be negative.");
        }

        return $quantity;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
