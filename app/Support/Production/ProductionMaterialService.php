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

use App\Models\ProductionConsumptionRecord;
use App\Models\ProductionMaterialIssue;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionMaterialReturn;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Support\Facades\DB;

/**
 * Material flow of a production order (PLAN Phase 9, doc 11.4).
 *
 * Issues post `outward` and returns post `inward` - both through
 * StockPostingService, the single writer - and each document row links its
 * `stock_movement_id`, so document and ledger can never disagree.
 * Consumption books nothing against stock; it splits the issued pool into
 * consumed + wastage and the service refuses to let recorded values exceed
 *
 *     issued - returned   (the pool that identity says must equal consumed)
 */
class ProductionMaterialService
{
    public const PRECISION = 6;

    private const EPSILON = 0.0000005;

    public function __construct(
        private readonly StockPostingService $stockPosting,
    ) {}

    /**
     * Issue material lines to the floor (order must be in progress).
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, ProductionMaterialIssue>
     *
     * @throws ProductionException
     */
    public function issue(ProductionOrder $order, array $lines, User $actor): array
    {
        if ($lines === []) {
            throw new ProductionException('At least one material line is required to issue.');
        }

        return DB::transaction(function () use ($order, $lines, $actor): array {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_IN_PROGRESS], 'issue material on');

            $issued = [];

            foreach (array_values($lines) as $raw) {
                $line = (array) $raw;
                $requirement = $this->resolveRequirement($locked, $line);
                $quantity = $this->positiveQuantity($line, 'Issue');
                $godownId = $this->requiredGodown($line);

                $movement = $this->post($locked, $requirement, 'issue', [
                    'godown_id' => $godownId,
                    'location_id' => $this->nullableId($line['location_id'] ?? null),
                    'quantity' => $quantity,
                    'note' => $this->nullableTrimmed($line['notes'] ?? null),
                ], $actor);

                $issued[] = ProductionMaterialIssue::create([
                    'company_id' => (int) $locked->company_id,
                    'production_order_id' => $locked->id,
                    'material_requirement_id' => $requirement->id,
                    'product_id' => $requirement->product_id,
                    'product_variant_id' => $requirement->product_variant_id,
                    'stock_unit_id' => $requirement->stock_unit_id,
                    'quantity' => $quantity,
                    'godown_id' => $godownId,
                    'location_id' => $this->nullableId($line['location_id'] ?? null),
                    'department_id' => $locked->department_id,
                    'stock_movement_id' => $movement->id,
                    'issued_by' => $actor->id,
                    'issued_at' => now(),
                    'notes' => $this->nullableTrimmed($line['notes'] ?? null),
                ]);
            }

            return $issued;
        });
    }

    /**
     * Return issued material to store (also allowed after cancellation, so
     * a cancelled order's floor stock can come back). Cumulative returns can
     * never exceed cumulative issues per requirement.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, ProductionMaterialReturn>
     *
     * @throws ProductionException
     */
    public function returnMaterials(ProductionOrder $order, array $lines, User $actor): array
    {
        if ($lines === []) {
            throw new ProductionException('At least one material line is required to return.');
        }

        return DB::transaction(function () use ($order, $lines, $actor): array {
            $locked = $this->lockOrder(
                $order,
                [ProductionOrder::STATUS_IN_PROGRESS, ProductionOrder::STATUS_CANCELLED],
                'return material on',
            );

            $returned = [];

            foreach (array_values($lines) as $raw) {
                $line = (array) $raw;
                $requirement = $this->resolveRequirement($locked, $line);
                $quantity = $this->positiveQuantity($line, 'Return');
                $godownId = $this->requiredGodown($line);

                $alreadyIssued = $requirement->issuedTotal();
                $alreadyReturned = $requirement->returnedTotal();

                if (round($alreadyReturned + $quantity - $alreadyIssued, self::PRECISION) > self::EPSILON) {
                    throw new ProductionException(sprintf(
                        'Cannot return %s: only %s has been issued for this material (%s already returned).',
                        $this->fmt($quantity),
                        $this->fmt($alreadyIssued),
                        $this->fmt($alreadyReturned),
                    ));
                }

                $movement = $this->post($locked, $requirement, 'return', [
                    'godown_id' => $godownId,
                    'location_id' => $this->nullableId($line['location_id'] ?? null),
                    'quantity' => $quantity,
                    'note' => $this->nullableTrimmed($line['notes'] ?? null),
                ], $actor);

                $returned[] = ProductionMaterialReturn::create([
                    'company_id' => (int) $locked->company_id,
                    'production_order_id' => $locked->id,
                    'material_requirement_id' => $requirement->id,
                    'product_id' => $requirement->product_id,
                    'product_variant_id' => $requirement->product_variant_id,
                    'stock_unit_id' => $requirement->stock_unit_id,
                    'quantity' => $quantity,
                    'godown_id' => $godownId,
                    'location_id' => $this->nullableId($line['location_id'] ?? null),
                    'department_id' => $locked->department_id,
                    'stock_movement_id' => $movement->id,
                    'returned_by' => $actor->id,
                    'returned_at' => now(),
                    'notes' => $this->nullableTrimmed($line['notes'] ?? null),
                ]);
            }

            return $returned;
        });
    }

    /**
     * Record actual consumption + wastage for issued material. Never posts
     * stock; refuses to exceed the `issued - returned` pool so the PLAN
     * identity `issued - returned - wastage == consumed` stays reachable.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, ProductionConsumptionRecord>
     *
     * @throws ProductionException
     */
    public function recordConsumption(ProductionOrder $order, array $lines, User $actor): array
    {
        if ($lines === []) {
            throw new ProductionException('At least one material line is required to record consumption.');
        }

        return DB::transaction(function () use ($order, $lines, $actor): array {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_IN_PROGRESS], 'record consumption on');

            $records = [];

            foreach (array_values($lines) as $raw) {
                $line = (array) $raw;
                $requirement = $this->resolveRequirement($locked, $line);

                $consumed = round((float) ($line['consumed_quantity'] ?? 0), self::PRECISION);
                $wastage = round((float) ($line['wastage_quantity'] ?? 0), self::PRECISION);

                if ($consumed < 0 || $wastage < 0) {
                    throw new ProductionException('Consumed and wastage quantities cannot be negative.');
                }

                if (round($consumed + $wastage, self::PRECISION) <= 0) {
                    throw new ProductionException(
                        'Record at least one quantity greater than zero (consumed or wastage).',
                    );
                }

                $pool = round($requirement->issuedTotal() - $requirement->returnedTotal(), self::PRECISION);
                $booked = round($requirement->consumedTotal() + $requirement->wastageTotal(), self::PRECISION);
                $left = round($pool - $booked, self::PRECISION);

                if (round($consumed + $wastage - $left, self::PRECISION) > self::EPSILON) {
                    throw new ProductionException(sprintf(
                        'Cannot record %s consumed + %s wastage: only %s of issued material is left after returns for this requirement.',
                        $this->fmt($consumed),
                        $this->fmt($wastage),
                        $this->fmt(max(0.0, $left)),
                    ));
                }

                $records[] = ProductionConsumptionRecord::create([
                    'company_id' => (int) $locked->company_id,
                    'production_order_id' => $locked->id,
                    'material_requirement_id' => $requirement->id,
                    'product_id' => $requirement->product_id,
                    'product_variant_id' => $requirement->product_variant_id,
                    'stock_unit_id' => $requirement->stock_unit_id,
                    'consumed_quantity' => $consumed,
                    'wastage_quantity' => $wastage,
                    'recorded_by' => $actor->id,
                    'recorded_at' => now(),
                    'notes' => $this->nullableTrimmed($line['notes'] ?? null),
                ]);
            }

            return $records;
        });
    }

    // ------------------------------------------------------------------ helpers

    private function lockOrder(ProductionOrder $order, array $allowedStatuses, string $action): ProductionOrder
    {
        $locked = ProductionOrder::query()
            ->whereKey($order->id)
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            throw new ProductionException('Production order no longer exists.');
        }

        if (! in_array($locked->status, $allowedStatuses, true)) {
            throw new ProductionException(sprintf(
                'Cannot %s production order %s while it is %s.',
                $action,
                $locked->order_number,
                $locked->status,
            ));
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $line
     *
     * @throws ProductionException
     */
    private function resolveRequirement(ProductionOrder $order, array $line): ProductionMaterialRequirement
    {
        $requirementId = (int) ($line['material_requirement_id'] ?? 0);

        if ($requirementId <= 0) {
            throw new ProductionException('Each line must reference a material requirement.');
        }

        $requirement = ProductionMaterialRequirement::query()
            ->whereKey($requirementId)
            ->where('production_order_id', $order->id)
            ->first();

        if ($requirement === null) {
            throw new ProductionException('Material requirement not found on this production order.');
        }

        return $requirement;
    }

    /**
     * @param  array<string, mixed>  $line
     *
     * @throws ProductionException
     */
    private function positiveQuantity(array $line, string $verb): float
    {
        $quantity = round((float) ($line['quantity'] ?? 0), self::PRECISION);

        if ($quantity <= 0) {
            throw new ProductionException("{$verb} quantity must be greater than zero.");
        }

        return $quantity;
    }

    /**
     * @param  array<string, mixed>  $line
     *
     * @throws ProductionException
     */
    private function requiredGodown(array $line): int
    {
        $godownId = (int) ($line['godown_id'] ?? 0);

        if ($godownId <= 0) {
            throw new ProductionException('A godown is required for every material line.');
        }

        return $godownId;
    }

    /**
     * Post through the single writer, mapping stock-domain errors onto the
     * production domain surface (same message, one exception type for UI).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ProductionException
     */
    private function post(ProductionOrder $order, ProductionMaterialRequirement $requirement, string $direction, array $attributes, User $actor)
    {
        $payload = array_merge([
            'company_id' => (int) $order->company_id,
            'product_id' => $requirement->product_id,
            'product_variant_id' => $requirement->product_variant_id,
            'department_id' => $order->department_id,
            'reference' => $order->order_number,
            'user_id' => $actor->id,
        ], $attributes);

        try {
            return $direction === 'issue'
                ? $this->stockPosting->issue($payload)
                : $this->stockPosting->receive($payload);
        } catch (InventoryException $e) {
            throw new ProductionException($e->getMessage());
        }
    }

    private function nullableId(mixed $value): ?int
    {
        return $value !== null && $value !== '' && (int) $value > 0 ? (int) $value : null;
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
