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
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductionStageAssignment;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductionStageTransfer;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * Phase 10 schema, audit registration, ledger immutability, the derived
 * balance gotcha and the master delete guards (PLAN Phase 10, task 10.1).
 */
class WipSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'production_routes',
        'production_route_stages',
        'production_stage_assignments',
        'production_stage_transfers',
        'production_stage_entries',
        'production_stage_balances',
        'production_stage_rejections',
    ];

    private Company $company;

    private Department $department;

    private Product $product;

    private Godown $godown;

    private Unit $unit;

    private ProductionStage $stage;

    private User $actor;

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

        $type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);

        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->godown = Godown::create([
            'company_id' => $this->company->id,
            'code' => 'MAIN',
            'name' => 'Main Store',
        ]);

        $this->unit = Unit::where('code', 'M')->firstOrFail();

        $this->stage = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
            'sort_order' => 2,
        ]);

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');
    }

    // ------------------------------------------------------------------ schema

    public function test_phase10_tables_and_route_snapshot_columns_exist(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        foreach (['production_route_id', 'production_route_code', 'production_route_name'] as $column) {
            $this->assertTrue(Schema::hasColumn('production_orders', $column), "Missing {$column}");
        }

        $snapshot = [
            'production_route_stage_id',
            'department_id',
            'depends_on_production_order_stage_id',
            'work_instructions',
            'quality_checkpoint',
            'allows_partial',
            'allows_rework',
            'source_unit_label',
            'target_unit_label',
        ];

        foreach ($snapshot as $column) {
            $this->assertTrue(
                Schema::hasColumn('production_order_stages', $column),
                "Missing snapshot column {$column}",
            );
        }
    }

    public function test_wip_tables_carry_no_finance_or_pricing_columns(): void
    {
        $forbidden = ['price', 'cost', 'rate', 'tax', 'gst', 'discount', 'currency', 'invoice', 'amount'];

        foreach (self::TABLES as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                foreach ($forbidden as $fragment) {
                    $this->assertStringNotContainsString(
                        $fragment,
                        strtolower($column),
                        "Forbidden finance column '{$column}' found in {$table}",
                    );
                }
            }
        }
    }

    // ------------------------------------------------------------------ audit

    public function test_route_and_wip_models_are_registered_for_audit(): void
    {
        $registered = [
            ProductionRoute::class,
            ProductionRouteStage::class,
            ProductionStageAssignment::class,
            ProductionStageTransfer::class,
            ProductionStageRejection::class,
        ];

        $auditable = config('audit.auditable');
        $morphMap = config('audit.morph_map');

        foreach ($registered as $model) {
            $this->assertContains($model, $auditable, "{$model} missing from audit.auditable");
            $this->assertArrayHasKey($model, $morphMap, "{$model} missing from audit.morph_map");
        }
    }

    public function test_the_ledger_and_the_derived_balance_are_excluded_from_audit(): void
    {
        // Exactly like stock_movements / stock_balances: the ledger IS the
        // record and the balance is derived, so neither is auditable.
        $this->assertNotContains(ProductionStageEntry::class, config('audit.auditable'));
        $this->assertNotContains(ProductionStageBalance::class, config('audit.auditable'));
        $this->assertArrayNotHasKey(ProductionStageEntry::class, config('audit.morph_map'));
        $this->assertArrayNotHasKey(ProductionStageBalance::class, config('audit.morph_map'));
    }

    // ------------------------------------------------------------- immutability

    public function test_wip_entries_are_append_only(): void
    {
        $entry = $this->makeEntry(['quantity' => 12.5]);

        try {
            $entry->update(['quantity' => 99]);
            $this->fail('Expected LogicException: WIP entries must never be updated.');
        } catch (LogicException) {
            $this->assertSame(12.5, $entry->fresh()->quantity);
        }

        try {
            $entry->delete();
            $this->fail('Expected LogicException: WIP entries must never be deleted.');
        } catch (LogicException) {
            $this->assertDatabaseHas('production_stage_entries', ['id' => $entry->id]);
        }
    }

    // ------------------------------------------------------- derived-balance gotcha

    public function test_two_null_department_balances_can_coexist_so_the_service_must_merge_them(): void
    {
        $order = $this->makeOrder();

        // MySQL/MariaDB (and SQLite) treat NULLs as DISTINCT inside a unique
        // index, so `psb_tuple_uniq` alone does NOT stop this — which is why
        // WipPostingService has to SELECT-then-INSERT inside the lock.
        ProductionStageBalance::create([
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'production_stage_id' => $this->stage->id,
            'department_id' => null,
            'good_quantity' => 10,
            'unit_id' => $this->unit->id,
        ]);

        ProductionStageBalance::create([
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'production_stage_id' => $this->stage->id,
            'department_id' => null,
            'good_quantity' => 5,
            'unit_id' => $this->unit->id,
        ]);

        $this->assertSame(
            2,
            ProductionStageBalance::query()
                ->where('production_order_id', $order->id)
                ->whereNull('department_id')
                ->count(),
        );

        // A real department still hits the unique index.
        ProductionStageBalance::create([
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'production_stage_id' => $this->stage->id,
            'department_id' => $this->department->id,
            'good_quantity' => 1,
            'unit_id' => $this->unit->id,
        ]);

        try {
            ProductionStageBalance::create([
                'company_id' => $this->company->id,
                'production_order_id' => $order->id,
                'production_stage_id' => $this->stage->id,
                'department_id' => $this->department->id,
                'good_quantity' => 2,
                'unit_id' => $this->unit->id,
            ]);
            $this->fail('Expected QueryException: the same (order, stage, department) tuple is unique.');
        } catch (QueryException) {
            $this->assertDatabaseCount('production_stage_balances', 3);
        }
    }

    // ------------------------------------------------------------ delete guards

    public function test_a_stage_used_by_a_route_cannot_be_deleted(): void
    {
        $route = $this->makeRoute();
        ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $route->id,
            'production_stage_id' => $this->stage->id,
            'sort_order' => 1,
        ]);

        $this->assertTrue($this->stage->hasChildren());

        try {
            $this->stage->delete();
            $this->fail('Expected QueryException: a routed stage must not delete.');
        } catch (QueryException) {
            $this->assertDatabaseHas('production_stages', ['id' => $this->stage->id]);
        }
    }

    public function test_a_stage_holding_wip_history_cannot_be_deleted(): void
    {
        $order = $this->makeOrder();
        $this->makeEntry(['production_order_id' => $order->id]);

        $this->assertTrue($this->stage->hasChildren());

        try {
            $this->stage->delete();
            $this->fail('Expected QueryException: WIP history must outlive the stage config.');
        } catch (QueryException) {
            $this->assertDatabaseHas('production_stages', ['id' => $this->stage->id]);
        }
    }

    public function test_a_department_carrying_wip_cannot_be_deleted(): void
    {
        $order = $this->makeOrder();

        ProductionStageBalance::create([
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'production_stage_id' => $this->stage->id,
            'department_id' => $this->department->id,
            'good_quantity' => 10,
            'unit_id' => $this->unit->id,
        ]);

        $this->assertTrue($this->department->hasChildren());

        try {
            $this->department->delete();
            $this->fail('Expected QueryException: a department with WIP must not delete.');
        } catch (QueryException) {
            $this->assertDatabaseHas('departments', ['id' => $this->department->id]);
        }
    }

    public function test_a_unit_used_by_wip_cannot_be_deleted(): void
    {
        $order = $this->makeOrder();
        $entry = $this->makeEntry(['production_order_id' => $order->id]);

        $this->assertSame($this->unit->id, $entry->unit_id);

        try {
            $this->unit->delete();
            $this->fail('Expected QueryException: a unit used by WIP must not delete.');
        } catch (QueryException) {
            $this->assertDatabaseHas('units', ['id' => $this->unit->id]);
        }
    }

    public function test_a_godown_holding_wip_history_cannot_be_deleted(): void
    {
        $order = $this->makeOrder();
        $this->makeEntry(['production_order_id' => $order->id]);

        // The FK is nullOnDelete (the annotation may vanish), so the guard is
        // the controller's: WIP history keeps the address readable forever.
        $this->actingAs($this->actor)
            ->delete(route('inventory.godowns.destroy', $this->godown))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('godowns', ['id' => $this->godown->id]);
    }

    public function test_a_route_used_by_an_order_cannot_be_deleted_but_its_history_survives(): void
    {
        $route = $this->makeRoute();
        $routeStage = ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $route->id,
            'production_stage_id' => $this->stage->id,
            'sort_order' => 1,
        ]);

        $order = ProductionOrder::create([
            'company_id' => $this->company->id,
            'order_number' => 'MO-000009',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'planned_quantity' => 100,
            'production_route_id' => $route->id,
            'production_route_code' => $route->code,
            'production_route_name' => $route->name,
        ]);

        $this->assertTrue($route->hasChildren());

        $route->delete();

        // D6: the order keeps its copied route identity even though the FK
        // was nulled and the route's stage rows cascaded away.
        $order->refresh();
        $this->assertNull($order->production_route_id);
        $this->assertSame('POP-ROUT', $order->production_route_code);
        $this->assertSame('Poplin Route', $order->production_route_name);
        $this->assertDatabaseMissing('production_route_stages', ['id' => $routeStage->id]);
    }

    // ------------------------------------------------------------------ helpers

    private function makeRoute(): ProductionRoute
    {
        return ProductionRoute::create([
            'company_id' => $this->company->id,
            'code' => 'POP-ROUT',
            'name' => 'Poplin Route',
            'applies_to' => ProductionRoute::APPLIES_PRODUCT,
            'product_id' => $this->product->id,
            'created_by' => $this->actor->id,
        ]);
    }

    private function makeOrder(): ProductionOrder
    {
        return ProductionOrder::create([
            'company_id' => $this->company->id,
            'order_number' => 'MO-'.str_pad((string) (ProductionOrder::max('id') + 1), 6, '0', STR_PAD_LEFT),
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_IN_PROGRESS,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'planned_quantity' => 100,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function makeEntry(array $overrides = []): ProductionStageEntry
    {
        $order = isset($overrides['production_order_id'])
            ? ProductionOrder::findOrFail($overrides['production_order_id'])
            : $this->makeOrder();

        return ProductionStageEntry::create($overrides + [
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'production_order_stage_id' => null,
            'production_stage_id' => $this->stage->id,
            'department_id' => $this->department->id,
            'type' => ProductionStageEntry::TYPE_INWARD,
            'bucket' => ProductionStageEntry::BUCKET_GOOD,
            'quantity' => 100,
            'unit_id' => $this->unit->id,
            'godown_id' => $this->godown->id,
            'reference' => 'MO-000001',
            'recorded_by' => $this->actor->id,
            'recorded_at' => now(),
        ]);
    }
}
