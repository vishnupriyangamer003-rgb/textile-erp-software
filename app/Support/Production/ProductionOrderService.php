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

use App\Models\Attachment;
use App\Models\BomVersion;
use App\Models\Department;
use App\Models\Product;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderSalesOrderLink;
use App\Models\ProductionOrderStage;
use App\Models\ProductionRoute;
use App\Models\ProductionStage;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bom\BomException;
use App\Support\Bom\BomExplosionService;
use App\Support\Bom\BomService;
use App\Support\Controls\AttachmentService;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use App\Support\Wip\RouteResolver;
use App\Support\Wip\WipPostingService;
use Illuminate\Support\Facades\DB;

/**
 * Production order lifecycle (PLAN Phase 9, doc 11.1/11.2):
 * create (method policy -> links -> requirement binding -> BOM explosion ->
 * stage snapshot) -> start -> per-stage progress -> complete / cancel.
 *
 * Completion is deliberately strict (PLAN tests): every snapshotted stage
 * must be completed, every material requirement must satisfy the identity
 * `issued - returned - wastage == consumed`, and at least one output must
 * have been received.
 */
class ProductionOrderService
{
    public const PRECISION = 6;

    private const EPSILON = 0.0000005;

    public function __construct(
        private readonly BomService $bomService,
        private readonly BomExplosionService $bomExplosion,
        private readonly UnitConverter $converter,
        private readonly RouteResolver $routeResolver,
        private readonly WipPostingService $wip,
    ) {}

    /**
     * Create a production order: method (with department policy), stage
     * snapshot, optional sales links + requirement binding, and material
     * requirements exploded from the BOM.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProductionException
     */
    public function create(array $data, User $actor): ProductionOrder
    {
        return DB::transaction(function () use ($data, $actor): ProductionOrder {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id ?? 0);

            if ($companyId <= 0) {
                throw new ProductionException('Company context is required to create a production order.');
            }

            $product = Product::query()
                ->where('id', (int) ($data['product_id'] ?? 0))
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($product === null) {
                throw new ProductionException('An active product is required to create a production order.');
            }

            $variantId = ! empty($data['product_variant_id']) ? (int) $data['product_variant_id'] : null;

            if ($variantId !== null && ProductVariant::query()
                ->where('id', $variantId)
                ->where('product_id', $product->id)
                ->doesntExist()) {
                throw new ProductionException('Selected variant does not belong to the chosen product.');
            }

            $department = $this->resolveDepartment($companyId, $data['department_id'] ?? null);
            $method = $this->resolveMethod($department, $data['method'] ?? null);

            $planned = round((float) ($data['planned_quantity'] ?? 0), self::PRECISION);

            if ($planned <= 0) {
                throw new ProductionException('Planned quantity must be greater than zero.');
            }

            $stockUnit = $this->resolveStockUnit($companyId, $product, $data['stock_unit_id'] ?? null);

            $order = ProductionOrder::create([
                'company_id' => $companyId,
                'order_number' => $this->resolveOrderNumber($companyId, $data['order_number'] ?? null),
                'method' => $method,
                'status' => ProductionOrder::STATUS_DRAFT,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'stock_unit_id' => $stockUnit->id,
                'planned_quantity' => $planned,
                'bom_version_id' => null,
                'department_id' => $department?->id,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            // PLAN Phase 10, decision D6: bind the route that applies to this
            // product/variant/process AT CREATION and copy its stage sequence
            // onto the order, so every later route edit affects FUTURE orders
            // only. No matching route (or a route without stages) keeps the
            // plain Phase 9 snapshot — behaviour is unchanged for companies
            // that have not configured routes yet.
            $route = $this->routeResolver->matchRoute($order);

            if ($route !== null && $route->routeStages()->where('is_active', true)->exists()) {
                $order->forceFill([
                    'production_route_id' => $route->id,
                    'production_route_code' => $route->code,
                    'production_route_name' => $route->name,
                ])->save();
            } else {
                $route = null;
            }

            $this->snapshotStages($order, $companyId, $route);

            $links = (array) ($data['links'] ?? []);

            if ($method === ProductionOrder::METHOD_ORDER_BASED) {
                foreach ($links as $link) {
                    $this->attachLink($order, (array) $link);
                }
            } elseif ($links !== []) {
                throw new ProductionException('Stock-based production orders cannot be linked to sales order lines.');
            }

            if (! empty($data['sales_production_requirement_id'])) {
                $this->attachRequirement($order, (int) $data['sales_production_requirement_id']);
            }

            $bomVersion = $this->resolveBomVersion($companyId, $product, $variantId, $data['bom_version_id'] ?? null);

            if ($bomVersion !== null) {
                $order->forceFill(['bom_version_id' => $bomVersion->id])->save();
                $this->explodeRequirements($order, $bomVersion, $companyId, $actor);
            }

            return $order->load([
                'links', 'materialRequirements', 'stages', 'product', 'variant', 'stockUnit', 'department',
            ]);
        });
    }

    /**
     * draft -> in_progress. Order-based orders must have at least one
     * linked sales order line first (doc 11.1: the method's whole point is
     * allocating good output to those lines).
     *
     * @throws ProductionException
     */
    public function start(ProductionOrder $order, User $actor): ProductionOrder
    {
        return DB::transaction(function () use ($order, $actor): ProductionOrder {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_DRAFT], 'start');

            if ($locked->method === ProductionOrder::METHOD_ORDER_BASED && ! $locked->links()->exists()) {
                throw new ProductionException(
                    "Order-based production order {$locked->order_number} needs at least one linked sales order line before it can start.",
                );
            }

            $locked->forceFill([
                'status' => ProductionOrder::STATUS_IN_PROGRESS,
                'started_at' => now(),
            ])->save();

            // PLAN Phase 10, decision D3: the planned batch stands on the
            // floor from stage one the moment the order starts, so the WIP
            // board never shows an in-progress order as invisible.
            $this->putBatchOnTheFloor($locked, $actor);

            return $locked;
        });
    }

    /**
     * Attach a sales order line as an output claim (order-based only).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProductionException
     */
    public function linkSalesOrder(ProductionOrder $order, array $data, User $actor): ProductionOrderSalesOrderLink
    {
        return DB::transaction(function () use ($order, $data): ProductionOrderSalesOrderLink {
            $locked = $this->lockOrder(
                $order,
                [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS],
                'link a sales order to',
            );

            if ($locked->method !== ProductionOrder::METHOD_ORDER_BASED) {
                throw new ProductionException('Sales order lines can only be linked to order-based production orders.');
            }

            return $this->attachLink($locked, $data);
        });
    }

    /**
     * Bind a pending SalesProductionRequirement to this order
     * (pending -> linked_to_production).
     *
     * @throws ProductionException
     */
    public function bindRequirement(ProductionOrder $order, int $requirementId, User $actor): SalesProductionRequirement
    {
        return DB::transaction(function () use ($order, $requirementId): SalesProductionRequirement {
            $locked = $this->lockOrder(
                $order,
                [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS],
                'bind a production requirement to',
            );

            return $this->attachRequirement($locked, $requirementId);
        });
    }

    /**
     * Add a manual material requirement (BOM-less jobs).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProductionException
     */
    public function addMaterialRequirement(ProductionOrder $order, array $data, User $actor): ProductionMaterialRequirement
    {
        return DB::transaction(function () use ($order, $data): ProductionMaterialRequirement {
            $locked = $this->lockOrder(
                $order,
                [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS],
                'add material to',
            );

            $companyId = (int) $locked->company_id;

            $product = Product::query()
                ->where('id', (int) ($data['product_id'] ?? 0))
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($product === null) {
                throw new ProductionException('An active component product is required.');
            }

            $variantId = ! empty($data['product_variant_id']) ? (int) $data['product_variant_id'] : null;

            if ($variantId !== null && ProductVariant::query()
                ->where('id', $variantId)
                ->where('product_id', $product->id)
                ->doesntExist()) {
                throw new ProductionException('Selected variant does not belong to the chosen component.');
            }

            $exists = ProductionMaterialRequirement::query()
                ->where('production_order_id', $locked->id)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variantId)
                ->exists();

            if ($exists) {
                throw new ProductionException(
                    "A material requirement for {$product->code} already exists on this order - issue against the existing line.",
                );
            }

            $quantity = round((float) ($data['quantity'] ?? 0), self::PRECISION);

            if ($quantity <= 0) {
                throw new ProductionException('Required quantity must be greater than zero.');
            }

            $fromUnitId = ! empty($data['unit_id']) ? (int) $data['unit_id'] : null;

            if ($fromUnitId !== null) {
                $fromUnit = Unit::query()->where('id', $fromUnitId)->where('is_active', true)->first();

                if ($fromUnit === null) {
                    throw new ProductionException('Selected unit does not exist or is inactive.');
                }
            }

            [$fromUnitId, $stockUnitId] = $this->resolveComponentUnits($companyId, $product, $fromUnitId);
            $requiredStock = $this->convertToStockUnit($product, $quantity, $fromUnitId, $stockUnitId);

            return ProductionMaterialRequirement::create([
                'company_id' => $companyId,
                'production_order_id' => $locked->id,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'unit_id' => $fromUnitId,
                'required_quantity' => $quantity,
                'stock_unit_id' => $stockUnitId,
                'required_stock_quantity' => $requiredStock,
                'bom_item_id' => null,
                'stage_hint' => $this->nullableTrimmed($data['stage_hint'] ?? null),
                'is_optional' => (bool) ($data['is_optional'] ?? false),
                'source' => ProductionMaterialRequirement::SOURCE_MANUAL,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
            ]);
        });
    }

    /**
     * Mark one snapshotted stage completed (pending -> completed directly is
     * allowed; `started_at` is backfilled so the progress trail is never
     * blank).
     *
     * @throws ProductionException
     */
    public function completeStage(ProductionOrder $order, ProductionOrderStage $stage, User $actor): ProductionOrderStage
    {
        return DB::transaction(function () use ($order, $stage, $actor): ProductionOrderStage {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_IN_PROGRESS], 'record stage progress on');

            $lockedStage = ProductionOrderStage::query()
                ->whereKey($stage->id)
                ->where('production_order_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($lockedStage === null) {
                throw new ProductionException('Stage row not found on this production order.');
            }

            if ($lockedStage->isCompleted()) {
                throw new ProductionException("Stage {$lockedStage->name} is already completed.");
            }

            $lockedStage->forceFill([
                'status' => ProductionOrderStage::STATUS_COMPLETED,
                'started_at' => $lockedStage->started_at ?? now(),
                'completed_at' => now(),
                'completed_by' => $actor->id,
            ])->save();

            // PLAN Phase 10, decision D4: everything still good at this
            // stage moves to the next one in the same transaction (a
            // no-op at the last stage, and a no-op when the order never
            // put a batch on the floor).
            $nextStage = $this->stageAfter($locked, $lockedStage);

            if ($nextStage !== null) {
                $this->wip->advance($locked, $lockedStage, $nextStage, [
                    'user_id' => $actor->id,
                    'reason' => 'Stage completed',
                ]);
            }

            return $lockedStage;
        });
    }

    /**
     * Complete the order: all stages completed, every material requirement
     * satisfies the PLAN identity, and output was received (doc 11.2).
     *
     * @throws ProductionException
     */
    public function complete(ProductionOrder $order, User $actor): ProductionOrder
    {
        return DB::transaction(function () use ($order, $actor): ProductionOrder {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_IN_PROGRESS], 'complete');

            $stageRows = $locked->stages()->orderBy('sort_order')->orderBy('id')->get();

            if ($stageRows->isEmpty()) {
                throw new ProductionException(
                    "Production order {$locked->order_number} has no production stages to complete.",
                );
            }

            $incomplete = $stageRows->where('status', '!=', ProductionOrderStage::STATUS_COMPLETED);

            if ($incomplete->isNotEmpty()) {
                throw new ProductionException(sprintf(
                    'Cannot complete %s: stage(s) still pending: %s.',
                    $locked->order_number,
                    $incomplete->pluck('name')->implode(', '),
                ));
            }

            foreach ($locked->materialRequirements()->get() as $requirement) {
                $this->assertRequirementAccounted($locked, $requirement);
            }

            if ($locked->outputs()->count() === 0) {
                throw new ProductionException(
                    "Cannot complete {$locked->order_number}: record at least one production output first.",
                );
            }

            $locked->forceFill([
                'status' => ProductionOrder::STATUS_COMPLETED,
                'completed_at' => now(),
                'completed_by' => $actor->id,
            ])->save();

            // PLAN Phase 10: anything still on the floor leaves it now
            // (no-op when the order never put a batch on the floor).
            $this->wip->closeOnCompletion($locked, 'Order completed', ['user_id' => $actor->id]);

            return $locked;
        });
    }

    /**
     * Cancel a draft/in-progress order with no output yet; bound sales
     * requirements return to pending so they can be re-linked.
     *
     * @throws ProductionException
     */
    public function cancel(ProductionOrder $order, User $actor): ProductionOrder
    {
        return DB::transaction(function () use ($order, $actor): ProductionOrder {
            $locked = $this->lockOrder(
                $order,
                [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS],
                'cancel',
            );

            $hasOutput = $locked->received_good_quantity > 0
                || $locked->received_rejected_quantity > 0
                || $locked->received_rework_quantity > 0
                || $locked->received_scrap_quantity > 0
                || $locked->outputs()->exists();

            if ($hasOutput) {
                throw new ProductionException(
                    "Production order {$locked->order_number} already has output recorded and cannot be cancelled.",
                );
            }

            $locked->forceFill([
                'status' => ProductionOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
            ])->save();

            // PLAN Phase 10: the batch leaves the floor with the cancelled
            // order, stamped with the reason (no-op without WIP rows).
            $this->wip->closeOnCompletion($locked, 'Order cancelled', ['user_id' => $actor->id]);

            SalesProductionRequirement::query()
                ->where('production_order_id', $locked->id)
                ->where('status', SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION)
                ->orderBy('id')
                ->get()
                ->each(function (SalesProductionRequirement $requirement): void {
                    $requirement->forceFill([
                        'status' => SalesProductionRequirement::STATUS_PENDING,
                        'production_order_id' => null,
                    ])->save();
                });

            return $locked;
        });
    }

    /**
     * Delete a draft order. A draft can never hold stock history (issue,
     * return, consume and output all require in_progress), so every child
     * row is pure scaffolding and goes in FK dependency order; a bound
     * requirement reverts to pending exactly like cancel() does.
     *
     * @throws ProductionException
     */
    public function destroy(ProductionOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = $this->lockOrder($order, [ProductionOrder::STATUS_DRAFT], 'delete');

            SalesProductionRequirement::query()
                ->where('production_order_id', $locked->id)
                ->where('status', SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION)
                ->orderBy('id')
                ->get()
                ->each(function (SalesProductionRequirement $requirement): void {
                    $requirement->forceFill([
                        'status' => SalesProductionRequirement::STATUS_PENDING,
                        'production_order_id' => null,
                    ])->save();
                });

            $locked->issues()->delete();
            $locked->materialReturns()->delete();
            $locked->consumptionRecords()->delete();
            $locked->allocations()->delete();
            $locked->outputs()->delete();
            $locked->links()->delete();
            $locked->materialRequirements()->delete();
            $locked->stages()->delete();

            $locked->attachments()->get()->each(
                fn (Attachment $attachment) => app(AttachmentService::class)->detach($attachment),
            );

            $locked->delete();
        });
    }

    // ------------------------------------------------------------------ helpers

    /**
     * PLAN Phase 10, D3: post the planned quantity as good WIP at the
     * order's first stage. Skipped when the order already carries WIP rows
     * (idempotence) or has no stage row at all.
     */
    private function putBatchOnTheFloor(ProductionOrder $order, User $actor): void
    {
        if ($order->hasWip()) {
            return;
        }

        $first = $order->stages()->orderBy('sort_order')->orderBy('id')->first();

        if ($first === null) {
            return;
        }

        $this->wip->enter($order, $first, round((float) $order->planned_quantity, WipPostingService::PRECISION), [
            'user_id' => $actor->id,
            'reference' => $order->order_number,
            'notes' => 'Batch put on the floor at start',
        ]);
    }

    /**
     * The order stage that follows the given one in the resolved route
     * sequence (PLAN Phase 10, D4), or null at the last stage.
     */
    private function stageAfter(ProductionOrder $order, ProductionOrderStage $stage): ?ProductionOrderStage
    {
        $next = $this->routeResolver->resolveFor($order)->stageAfter((int) $stage->id);

        if ($next === null) {
            return null;
        }

        return ProductionOrderStage::query()
            ->whereKey($next->orderStageId)
            ->where('production_order_id', $order->id)
            ->first();
    }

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

    private function resolveDepartment(int $companyId, mixed $departmentId): ?Department
    {
        if ($departmentId === null || $departmentId === '' || (int) $departmentId <= 0) {
            return null;
        }

        $department = Department::query()
            ->where('id', (int) $departmentId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($department === null) {
            throw new ProductionException('Selected department does not exist or is inactive.');
        }

        return $department;
    }

    /**
     * Method policy (doc 11.1): department restrictions first, then
     * department default, else explicit method - both methods always remain
     * available at company level (no department = no restriction).
     *
     * @throws ProductionException
     */
    private function resolveMethod(?Department $department, mixed $requested): string
    {
        $permitted = $department?->permittedProductionMethods() ?? ProductionOrder::METHODS;

        $method = trim((string) ($requested ?? ''));

        if ($method === '') {
            $method = $department?->defaultProductionMethod() ?? '';

            if ($method === '') {
                throw new ProductionException(
                    'Manufacturing method is required (select order-based or stock-based).',
                );
            }
        }

        if (! in_array($method, ProductionOrder::METHODS, true)) {
            throw new ProductionException("Unknown manufacturing method '{$method}'.");
        }

        if (! in_array($method, $permitted, true)) {
            throw new ProductionException(sprintf(
                "Department %s does not permit the '%s' method. Permitted: %s.",
                $department?->name ?? '—',
                $method,
                implode(', ', $permitted),
            ));
        }

        return $method;
    }

    /**
     * Stock unit for the finished good: explicit choice, else the product's
     * configured stock (or production) unit - with the same anti-drift guard
     * SalesOrderService applies.
     *
     * @throws ProductionException
     */
    private function resolveStockUnit(int $companyId, Product $product, mixed $requested): Unit
    {
        $setting = ProductUnitSetting::query()
            ->where('company_id', $companyId)
            ->where('product_id', $product->id)
            ->first();

        if ($requested !== null && $requested !== '' && (int) $requested > 0) {
            $unit = Unit::query()->where('id', (int) $requested)->where('is_active', true)->first();

            if ($unit === null) {
                throw new ProductionException('Selected stock unit does not exist or is inactive.');
            }

            if ($setting?->stock_unit_id !== null && (int) $setting->stock_unit_id !== $unit->id) {
                $configured = Unit::find($setting->stock_unit_id);

                throw new ProductionException(sprintf(
                    'Unit drift refused for %s: configured stock unit is %s, not %s.',
                    $product->code,
                    $configured?->code ?? $setting->stock_unit_id,
                    $unit->code,
                ));
            }

            return $unit;
        }

        $unitId = $setting?->stock_unit_id ?? $setting?->production_unit_id;

        if ($unitId !== null) {
            $unit = Unit::query()->where('id', $unitId)->where('is_active', true)->first();

            if ($unit !== null) {
                return $unit;
            }
        }

        throw new ProductionException(
            "Configure a stock unit for {$product->code} in Product Unit Settings first.",
        );
    }

    /** @return array{0: int, 1: int} [fromUnitId, stockUnitId] */
    private function resolveComponentUnits(int $companyId, Product $product, ?int $requestedFromUnitId): array
    {
        $setting = ProductUnitSetting::query()
            ->where('company_id', $companyId)
            ->where('product_id', $product->id)
            ->first();

        $stockUnitId = (int) ($setting?->stock_unit_id ?? $setting?->production_unit_id ?? 0);

        if ($stockUnitId <= 0) {
            if ($requestedFromUnitId === null) {
                throw new ProductionException(
                    "Configure a stock unit for component {$product->code} in Product Unit Settings first.",
                );
            }

            // No configured stock unit: the BOM unit stands in as stock unit.
            $stockUnitId = $requestedFromUnitId;
        }

        $fromUnitId = $requestedFromUnitId ?? $stockUnitId;

        return [$fromUnitId, $stockUnitId];
    }

    /**
     * @throws ProductionException
     */
    private function convertToStockUnit(Product $product, float $quantity, int $fromUnitId, int $stockUnitId): float
    {
        if ($fromUnitId === $stockUnitId) {
            return round($quantity, self::PRECISION);
        }

        try {
            return $this->converter->convert($quantity, $fromUnitId, $stockUnitId, $product);
        } catch (UnitConversionException $e) {
            throw new ProductionException(
                "No unit conversion from unit #{$fromUnitId} to stock unit for {$product->code}: {$e->getMessage()}",
            );
        }
    }

    /**
     * @throws ProductionException
     */
    private function resolveOrderNumber(int $companyId, mixed $requested): string
    {
        $number = strtoupper(trim((string) ($requested ?? '')));

        if ($number !== '') {
            $exists = ProductionOrder::query()
                ->where('company_id', $companyId)
                ->where('order_number', $number)
                ->exists();

            if ($exists) {
                throw new ProductionException("Production order number {$number} already exists in this company.");
            }

            return $number;
        }

        $next = (int) ProductionOrder::query()->where('company_id', $companyId)->max('id') + 1;

        do {
            $candidate = 'MO-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (ProductionOrder::query()
            ->where('company_id', $companyId)
            ->where('order_number', $candidate)
            ->exists());

        return $candidate;
    }

    /**
     * Snapshot the company's active stages (or one default row so the
     * "completion requires all stages" rule always has something to check).
     *
     * When the order is bound to a route (PLAN Phase 10, D6), the ROUTE's
     * active stage sequence is copied instead — including the route's
     * department, work instructions, quality checkpoint, dependency,
     * partial/rework permissions and unit labels — so the order carries the
     * instructions it was built with even after the route is edited.
     */
    private function snapshotStages(ProductionOrder $order, int $companyId, ?ProductionRoute $route = null): void
    {
        if ($route !== null) {
            $copied = $this->snapshotRouteStages($order, $companyId, $route);

            if ($copied) {
                return;
            }
        }

        $stages = ProductionStage::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($stages->isEmpty()) {
            ProductionOrderStage::create([
                'company_id' => $companyId,
                'production_order_id' => $order->id,
                'production_stage_id' => null,
                'name' => 'Production',
                'sort_order' => 0,
                'status' => ProductionOrderStage::STATUS_PENDING,
            ]);

            return;
        }

        foreach ($stages as $stage) {
            ProductionOrderStage::create([
                'company_id' => $companyId,
                'production_order_id' => $order->id,
                'production_stage_id' => $stage->id,
                'name' => $stage->name,
                'sort_order' => $stage->sort_order,
                'status' => ProductionOrderStage::STATUS_PENDING,
            ]);
        }
    }

    /**
     * Copy a route's active stage rows onto the order (PLAN Phase 10, D6),
     * remapping the route's dependency links to the freshly created order
     * rows. Returns false when the route has no active stages, so the
     * caller can fall back to the company-wide snapshot.
     */
    private function snapshotRouteStages(ProductionOrder $order, int $companyId, ProductionRoute $route): bool
    {
        $routeStages = $route->routeStages()
            ->where('is_active', true)
            ->with('stage')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($routeStages->isEmpty()) {
            return false;
        }

        $created = [];

        foreach ($routeStages as $routeStage) {
            $created[$routeStage->id] = ProductionOrderStage::create([
                'company_id' => $companyId,
                'production_order_id' => $order->id,
                'production_stage_id' => $routeStage->production_stage_id,
                'production_route_stage_id' => $routeStage->id,
                'department_id' => $routeStage->department_id,
                'depends_on_production_order_stage_id' => null,
                'name' => $routeStage->stage->name ?? 'Stage',
                'sort_order' => $routeStage->sort_order,
                'status' => ProductionOrderStage::STATUS_PENDING,
                'work_instructions' => $routeStage->work_instructions,
                'quality_checkpoint' => $routeStage->quality_checkpoint,
                'allows_partial' => $routeStage->allows_partial,
                'allows_rework' => $routeStage->allows_rework,
                'source_unit_label' => $routeStage->inputUnit?->code,
                'target_unit_label' => $routeStage->outputUnit?->code,
            ]);
        }

        foreach ($routeStages as $routeStage) {
            $dependsOn = $routeStage->depends_on_route_stage_id;

            if ($dependsOn === null || ! isset($created[$dependsOn])) {
                continue;
            }

            $created[$routeStage->id]->forceFill([
                'depends_on_production_order_stage_id' => $created[$dependsOn]->id,
            ])->save();
        }

        return true;
    }

    /**
     * Validate + insert one sales order line link.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProductionException
     */
    private function attachLink(ProductionOrder $order, array $data): ProductionOrderSalesOrderLink
    {
        $companyId = (int) $order->company_id;

        $salesOrder = SalesOrder::query()
            ->where('id', (int) ($data['sales_order_id'] ?? 0))
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->first();

        if ($salesOrder === null) {
            throw new ProductionException('Sales order not found in this company.');
        }

        if (! in_array($salesOrder->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
            throw new ProductionException(
                "Sales order {$salesOrder->so_number} must be confirmed before linking to production.",
            );
        }

        $item = SalesOrderItem::query()
            ->where('id', (int) ($data['sales_order_item_id'] ?? 0))
            ->where('sales_order_id', $salesOrder->id)
            ->lockForUpdate()
            ->first();

        if ($item === null) {
            throw new ProductionException('Sales order line not found on that order.');
        }

        if (! in_array($item->status, [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED], true)) {
            throw new ProductionException(
                "Line {$item->line_no} is '{$item->status}' and cannot be linked to production.",
            );
        }

        if ((int) $item->product_id !== (int) $order->product_id
            || (int) ($item->product_variant_id ?? 0) !== (int) ($order->product_variant_id ?? 0)) {
            throw new ProductionException(
                "Linked sales line {$item->line_no} must match the production order product and variant.",
            );
        }

        $duplicate = ProductionOrderSalesOrderLink::query()
            ->where('production_order_id', $order->id)
            ->where('sales_order_item_id', $item->id)
            ->exists();

        if ($duplicate) {
            throw new ProductionException(
                "Sales order line {$item->line_no} is already linked to this production order.",
            );
        }

        $remaining = round($item->unallocatedRemainingToDispatch(), self::PRECISION);

        $linked = array_key_exists('linked_quantity', $data) && $data['linked_quantity'] !== null && $data['linked_quantity'] !== ''
            ? round((float) $data['linked_quantity'], self::PRECISION)
            : $remaining;

        if ($linked <= 0) {
            throw new ProductionException('Linked quantity must be greater than zero.');
        }

        if (round($linked - $remaining, self::PRECISION) > 0) {
            throw new ProductionException(sprintf(
                'Cannot link %s on line %d: only %s remains unallocated to dispatch.',
                $this->fmt($linked),
                $item->line_no,
                $this->fmt($remaining),
            ));
        }

        return ProductionOrderSalesOrderLink::create([
            'company_id' => $companyId,
            'production_order_id' => $order->id,
            'sales_order_id' => $salesOrder->id,
            'sales_order_item_id' => $item->id,
            'product_id' => $order->product_id,
            'product_variant_id' => $order->product_variant_id,
            'linked_quantity' => $linked,
            'allocated_quantity' => 0,
        ]);
    }

    /**
     * pending -> linked_to_production (Phase 8 boundary, doc 14).
     *
     * @throws ProductionException
     */
    private function attachRequirement(ProductionOrder $order, int $requirementId): SalesProductionRequirement
    {
        $requirement = SalesProductionRequirement::query()
            ->whereKey($requirementId)
            ->where('company_id', (int) $order->company_id)
            ->lockForUpdate()
            ->first();

        if ($requirement === null) {
            throw new ProductionException('Production requirement not found in this company.');
        }

        if ($requirement->status !== SalesProductionRequirement::STATUS_PENDING
            || $requirement->production_order_id !== null) {
            throw new ProductionException(
                'Only pending production requirements not yet linked to a production order can be attached.',
            );
        }

        if ((int) $requirement->product_id !== (int) $order->product_id) {
            throw new ProductionException(
                "Requirement is for product #{$requirement->product_id}, not this production order's product.",
            );
        }

        $requirement->forceFill([
            'production_order_id' => $order->id,
            'status' => SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
        ])->save();

        return $requirement;
    }

    /**
     * @throws ProductionException
     */
    private function resolveBomVersion(int $companyId, Product $product, ?int $variantId, mixed $requestedVersionId): ?BomVersion
    {
        if ($requestedVersionId !== null && $requestedVersionId !== '' && (int) $requestedVersionId > 0) {
            $version = BomVersion::query()->with('header')->find((int) $requestedVersionId);

            if ($version === null || (int) $version->company_id !== $companyId) {
                throw new ProductionException('BOM version not found in this company.');
            }

            if ((int) $version->header->product_id !== (int) $product->id
                || (int) ($version->header->product_variant_id ?? 0) !== (int) ($variantId ?? 0)) {
                throw new ProductionException('Selected BOM version belongs to a different product or variant.');
            }

            return $version;
        }

        try {
            return $this->bomService->findActiveVersionForProduct($companyId, $product->id, $variantId);
        } catch (BomException $e) {
            throw new ProductionException($e->getMessage());
        }
    }

    /**
     * Step 3 of the lifecycle (doc 11.2): explode the BOM for the planned
     * quantity into stock-unit requirements.
     *
     * @throws ProductionException
     */
    private function explodeRequirements(ProductionOrder $order, BomVersion $bomVersion, int $companyId, User $actor): void
    {
        try {
            $result = $this->bomExplosion->explode(
                version: $bomVersion,
                targetQty: (float) $order->planned_quantity,
                targetUnit: $order->stock_unit_id,
                asOf: now(),
                persistSnapshots: true,
                actor: $actor,
                contextType: 'production_order',
                contextId: $order->id,
            );
        } catch (BomException $e) {
            throw new ProductionException("Material requirements could not be calculated: {$e->getMessage()}");
        }

        foreach ($result->consolidatedLeaves as $leaf) {
            $component = Product::query()->find($leaf['product_id']);

            if ($component === null) {
                continue;
            }

            $variantId = ! empty($leaf['product_variant_id']) ? (int) $leaf['product_variant_id'] : null;
            $fromUnitId = ! empty($leaf['unit_id']) ? (int) $leaf['unit_id'] : null;
            $required = round((float) $leaf['required_quantity'], self::PRECISION);

            [$fromUnitId, $stockUnitId] = $this->resolveComponentUnits($companyId, $component, $fromUnitId);
            $requiredStock = $this->convertToStockUnit($component, $required, $fromUnitId, $stockUnitId);

            ProductionMaterialRequirement::create([
                'company_id' => $companyId,
                'production_order_id' => $order->id,
                'product_id' => $component->id,
                'product_variant_id' => $variantId,
                'unit_id' => $fromUnitId,
                'required_quantity' => $required,
                'stock_unit_id' => $stockUnitId,
                'required_stock_quantity' => $requiredStock,
                'bom_item_id' => null,
                'stage_hint' => null,
                'is_optional' => (bool) ($leaf['is_optional'] ?? false),
                'source' => ProductionMaterialRequirement::SOURCE_BOM,
                'notes' => null,
            ]);
        }
    }

    /**
     * PLAN identity gate: `issued - returned - wastage == consumed` for
     * every requirement before the order may complete.
     *
     * @throws ProductionException
     */
    private function assertRequirementAccounted(ProductionOrder $order, ProductionMaterialRequirement $requirement): void
    {
        $unaccounted = $requirement->unaccountedQuantity();

        if (abs($unaccounted) < self::EPSILON) {
            return;
        }

        $productCode = Product::query()->whereKey($requirement->product_id)->value('code') ?? "#{$requirement->product_id}";

        if ($unaccounted > 0) {
            throw new ProductionException(sprintf(
                'Cannot complete %s: %s has %s issued but only %s accounted for (returned %s, wastage %s, consumed %s) - record the rest as consumption or return it.',
                $order->order_number,
                $productCode,
                $this->fmt($requirement->issuedTotal()),
                $this->fmt($requirement->issuedTotal() - $unaccounted),
                $this->fmt($requirement->returnedTotal()),
                $this->fmt($requirement->wastageTotal()),
                $this->fmt($requirement->consumedTotal()),
            ));
        }

        throw new ProductionException(sprintf(
            'Cannot complete %s: recorded consumption for %s exceeds issued material minus returns.',
            $order->order_number,
            $productCode,
        ));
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
