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

namespace Tests\Feature\Wip;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Production\ProductionOrderService;
use App\Support\Wip\RouteResolver;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Route resolution ladder + D6 snapshot immutability (PLAN Phase 10,
 * doc 12.1 "configurable by product type, product, variant or process").
 */
class RouteResolverTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Department $department;

    private ProductType $type;

    private Product $product;

    private Unit $unit;

    private ProductionStage $weave;

    private ProductionStage $dye;

    private User $actor;

    private ProductionOrderService $orders;

    private RouteResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);

        $branch = Branch::create([
            'company_id' => $this->company->id,
            'code' => 'MAIN',
            'name' => 'Main Branch',
        ]);

        $this->department = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
        ]);

        $this->type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);

        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->unit = Unit::where('code', 'M')->firstOrFail();

        $this->weave = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'WEAV',
            'name' => 'Weaving',
            'sort_order' => 10,
        ]);

        $this->dye = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
            'sort_order' => 20,
        ]);

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');

        $this->orders = app(ProductionOrderService::class);
        $this->resolver = app(RouteResolver::class);
    }

    // ---------------------------------------------------------------- ladder

    public function test_the_most_specific_route_wins_from_variant_down_to_all(): void
    {
        $variant = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'sku' => 'POP1-RED',
            'name' => 'Red Poplin',
            'combination' => [],
            'combo_hash' => sha1('poplin-red'),
        ]);

        $all = $this->route('R-ALL', ProductionRoute::APPLIES_ALL);
        $default = $this->route('R-DEF', ProductionRoute::APPLIES_ALL, ['is_default' => true]);
        $process = $this->route('R-PROC', ProductionRoute::APPLIES_PROCESS, ['department_id' => $this->department->id]);
        $byType = $this->route('R-PTYPE', ProductionRoute::APPLIES_PRODUCT_TYPE, ['product_type_id' => $this->type->id]);
        $byProduct = $this->route('R-PROD', ProductionRoute::APPLIES_PRODUCT, ['product_id' => $this->product->id]);
        $byVariant = $this->route('R-VAR', ProductionRoute::APPLIES_VARIANT, ['product_variant_id' => $variant->id]);

        $order = $this->bareOrder([
            'product_variant_id' => $variant->id,
            'department_id' => $this->department->id,
        ]);

        $this->assertSame($byVariant->id, $this->resolver->matchRoute($order)?->id, 'variant must win');

        $ladder = [
            [$byVariant, $byProduct],
            [$byProduct, $byType],
            [$byType, $process],
            [$process, $default],
            [$default, $all],
        ];

        foreach ($ladder as [$retire, $expected]) {
            $retire->update(['is_active' => false]);

            $this->assertSame(
                $expected->id,
                $this->resolver->matchRoute($order)?->id,
                "after retiring {$retire->code}, {$expected->code} must win",
            );
        }

        $all->update(['is_active' => false]);

        $this->assertNull($this->resolver->matchRoute($order));
    }

    public function test_routes_for_other_products_companies_or_states_never_match(): void
    {
        $other = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->type->id,
            'code' => 'OTHER',
            'name' => 'Other Cloth',
        ]);

        $this->route('R-OTHER', ProductionRoute::APPLIES_PRODUCT, ['product_id' => $other->id]);
        $this->route('R-OFF', ProductionRoute::APPLIES_PRODUCT, ['product_id' => $this->product->id, 'is_active' => false]);

        $foreign = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        ProductionRoute::create([
            'company_id' => $foreign->id,
            'code' => 'R-FOR',
            'name' => 'Foreign route',
            'applies_to' => ProductionRoute::APPLIES_ALL,
        ]);

        $this->assertNull($this->resolver->matchRoute($this->bareOrder()));
    }

    // -------------------------------------------------------------- binding

    public function test_create_binds_the_route_and_copies_its_stage_sequence_onto_the_order(): void
    {
        $route = $this->productRoute();

        $first = ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $route->id,
            'production_stage_id' => $this->weave->id,
            'sort_order' => 1,
            'department_id' => $this->department->id,
            'work_instructions' => 'Check warp tension before weaving',
            'quality_checkpoint' => 'Selvedge intact',
            'allows_partial' => false,
        ]);

        ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $route->id,
            'production_stage_id' => $this->dye->id,
            'sort_order' => 2,
            'depends_on_route_stage_id' => $first->id,
            'work_instructions' => 'Dye at 60C',
            'allows_rework' => false,
        ]);

        $order = $this->makeOrder();

        $order->refresh();

        // The order stores the route id PLUS its own copies (D6).
        $this->assertSame($route->id, $order->production_route_id);
        $this->assertSame('R-PROD', $order->production_route_code);
        $this->assertSame('Route R-PROD', $order->production_route_name);

        $stages = $order->stages()->orderBy('sort_order')->get();

        $this->assertCount(2, $stages);

        $this->assertSame($this->weave->id, $stages[0]->production_stage_id);
        $this->assertSame($first->id, $stages[0]->production_route_stage_id);
        $this->assertSame($this->department->id, $stages[0]->department_id);
        $this->assertSame('Check warp tension before weaving', $stages[0]->work_instructions);
        $this->assertSame('Selvedge intact', $stages[0]->quality_checkpoint);
        $this->assertFalse((bool) $stages[0]->allows_partial);

        $this->assertSame($stages[0]->id, $stages[1]->depends_on_production_order_stage_id);
        $this->assertSame('Dye at 60C', $stages[1]->work_instructions);
        $this->assertFalse((bool) $stages[1]->allows_rework);
    }

    public function test_a_route_without_stage_rows_does_not_bind_but_is_still_suggested(): void
    {
        $route = $this->productRoute();

        $order = $this->makeOrder();

        $this->assertNull($order->fresh()->production_route_id, 'an empty route must not bind');

        $snapshot = $this->resolver->resolveFor($order->fresh());

        $this->assertFalse($snapshot->bound);
        $this->assertSame($route->id, $snapshot->routeId, 'the ladder still suggests it for later binding');
        $this->assertCount(2, $snapshot->stages, 'the company stage snapshot is kept');
    }

    public function test_editing_or_deactivating_a_route_never_rewrites_a_started_order(): void
    {
        $route = $this->productRoute();

        ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $route->id,
            'production_stage_id' => $this->weave->id,
            'sort_order' => 1,
            'work_instructions' => 'Check warp tension before weaving',
            'allows_partial' => false,
        ]);

        $order = $this->makeOrder();
        $order->refresh();

        // The route is edited AND deactivated after the order exists.
        $route->update(['code' => 'R-NEW', 'name' => 'Renamed route', 'is_active' => false]);
        $route->routeStages()->first()->update(['work_instructions' => 'Something else entirely', 'allows_partial' => true]);

        $order->refresh();
        $stage = $order->stages()->orderBy('sort_order')->first();

        $this->assertSame('R-PROD', $order->production_route_code, 'the order keeps its copied code');
        $this->assertSame('Route R-PROD', $order->production_route_name, 'the order keeps its copied name');
        $this->assertSame('Check warp tension before weaving', $stage->work_instructions, 'the snapshot is immutable (I6)');
        $this->assertFalse((bool) $stage->allows_partial);

        $snapshot = $this->resolver->resolveFor($order);

        $this->assertTrue($snapshot->bound);
        $this->assertSame('R-PROD', $snapshot->code, 'resolution reads the order copies, not the live route');
    }

    // ----------------------------------------------------------- synthesized

    public function test_without_a_route_the_snapshot_is_synthesized_from_the_order_stages(): void
    {
        $order = $this->makeOrder();

        $snapshot = $this->resolver->resolveFor($order);

        $this->assertFalse($snapshot->bound);
        $this->assertNull($snapshot->routeId);
        $this->assertNull($snapshot->code);
        $this->assertCount(2, $snapshot->stages);

        $this->assertSame('Weaving', $snapshot->firstStage()?->name);
        $this->assertSame('Dyeing', $snapshot->lastStage()?->name);

        $after = $snapshot->stageAfter($snapshot->firstStage()->orderStageId);
        $this->assertSame($snapshot->lastStage()->orderStageId, $after?->orderStageId);

        $this->assertNull($snapshot->stageAfter($snapshot->lastStage()->orderStageId), 'nothing after the last stage');
    }

    // ---------------------------------------------------------------- helpers

    private function productRoute(): ProductionRoute
    {
        return $this->route('R-PROD', ProductionRoute::APPLIES_PRODUCT, ['product_id' => $this->product->id]);
    }

    private function route(string $code, string $appliesTo, array $overrides = []): ProductionRoute
    {
        return ProductionRoute::create($overrides + [
            'company_id' => $this->company->id,
            'code' => $code,
            'name' => "Route {$code}",
            'applies_to' => $appliesTo,
        ]);
    }

    /** Order built straight in the DB — for pure ladder tests. */
    private function bareOrder(array $overrides = []): ProductionOrder
    {
        return ProductionOrder::create($overrides + [
            'company_id' => $this->company->id,
            'order_number' => 'MO-'.str_pad((string) (ProductionOrder::max('id') + 1), 6, '0', STR_PAD_LEFT),
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'planned_quantity' => 100,
        ]);
    }

    /** Order created through the service, so D6 binding runs. */
    private function makeOrder(array $data = []): ProductionOrder
    {
        return $this->orders->create($data + [
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'planned_quantity' => 100,
            'stock_unit_id' => $this->unit->id,
        ], $this->actor);
    }
}
