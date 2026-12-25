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

namespace Tests\Feature\Production;

use App\Models\Company;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionConsumptionRecord;
use App\Models\ProductionMaterialIssue;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionMaterialReturn;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderSalesOrderLink;
use App\Models\ProductionOrderStage;
use App\Models\ProductionOutput;
use App\Models\ProductionOutputAllocation;
use App\Models\ProductionStage;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 9 schema, audit registration, finance-column purity, and master
 * delete guards (PLAN Phase 9, M9.1).
 */
class ProductionSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Godown $godown;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);

        $type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'GAR',
            'name' => 'Garment',
        ]);

        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'SHIRT-1',
            'name' => 'Poplin Shirt',
        ]);

        $this->godown = Godown::create([
            'company_id' => $this->company->id,
            'code' => 'FG',
            'name' => 'Finished Goods',
        ]);

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');
    }

    public function test_phase9_tables_and_department_policy_columns_exist(): void
    {
        $tables = [
            'production_orders',
            'production_order_sales_order_links',
            'production_material_requirements',
            'production_material_issues',
            'production_material_returns',
            'production_consumption_records',
            'production_outputs',
            'production_output_allocations',
            'production_stages',
            'production_order_stages',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        $this->assertTrue(Schema::hasColumn('departments', 'permitted_production_methods'));
        $this->assertTrue(Schema::hasColumn('departments', 'default_production_method'));

        // Phase 8 boundary column now backed by a real FK on MySQL.
        $this->assertTrue(Schema::hasColumn('sales_production_requirements', 'production_order_id'));
    }

    public function test_production_tables_carry_no_finance_or_pricing_columns(): void
    {
        $tables = [
            'production_orders',
            'production_order_sales_order_links',
            'production_material_requirements',
            'production_material_issues',
            'production_material_returns',
            'production_consumption_records',
            'production_outputs',
            'production_output_allocations',
            'production_stages',
            'production_order_stages',
        ];

        $forbidden = ['price', 'cost', 'rate', 'tax', 'gst', 'discount', 'currency', 'invoice', 'amount'];

        foreach ($tables as $table) {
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

    public function test_every_production_model_is_registered_for_audit(): void
    {
        $models = [
            ProductionOrder::class,
            ProductionOrderSalesOrderLink::class,
            ProductionMaterialRequirement::class,
            ProductionMaterialIssue::class,
            ProductionMaterialReturn::class,
            ProductionConsumptionRecord::class,
            ProductionOutput::class,
            ProductionOutputAllocation::class,
            ProductionStage::class,
            ProductionOrderStage::class,
        ];

        $auditable = config('audit.auditable');
        $morphMap = config('audit.morph_map');

        foreach ($models as $model) {
            $this->assertContains($model, $auditable, "{$model} missing from audit.auditable");
            $this->assertArrayHasKey($model, $morphMap, "{$model} missing from audit.morph_map");
        }
    }

    public function test_master_deletes_are_restricted_by_production_history(): void
    {
        $unit = Unit::where('code', 'PC')->firstOrFail();

        $order = ProductionOrder::create([
            'company_id' => $this->company->id,
            'order_number' => 'MO-000001',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->product->id,
            'stock_unit_id' => $unit->id,
            'planned_quantity' => 10,
        ]);

        ProductionOutput::create([
            'company_id' => $this->company->id,
            'production_order_id' => $order->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => $unit->id,
            'good_quantity' => 10,
            'godown_id' => $this->godown->id,
        ]);

        try {
            $this->product->delete();
            $this->fail('Expected QueryException: product with production history must not delete.');
        } catch (QueryException) {
            $this->assertDatabaseHas('products', ['id' => $this->product->id]);
        }

        try {
            $this->godown->delete();
            $this->fail('Expected QueryException: godown with production output must not delete.');
        } catch (QueryException) {
            $this->assertDatabaseHas('godowns', ['id' => $this->godown->id]);
        }
    }
}
