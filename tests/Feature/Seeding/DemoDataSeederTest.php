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

namespace Tests\Feature\Seeding;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BomHeader;
use App\Models\BomVersion;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Models\ErpNotification;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionStage;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\StaffSalary;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XCompanyPlan;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\SuperAdmin\XRetentionSetting;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\SuperAdmin\XUiTheme;
use App\Models\User;
use App\Support\Bom\BomExplosionService;
use App\Support\Formula\FormulaService;
use App\Support\Inventory\StockPostingService;
use App\Support\Purchase\GoodsReceiptService;
use App\Support\Quality\QualityService;
use App\Support\Sales\SalesOrderService;
use App\Support\Units\PackageService;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use App\Support\Wip\WipPostingService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * Understandable dummy data (owner request: "while running the migration, make
 * the data understandable").
 *
 * Covers DemoDataSeeder — unit roles, product-specific conversions, the four
 * package stories and (Phase 4) the stock addresses + append-only ledger
 * story — its idempotency, and the local `migrate` hook in AppServiceProvider,
 * which must be inert during tests.
 */
class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------- the migrate hook

    public function test_migrating_alone_creates_no_demo_rows_during_tests(): void
    {
        // RefreshDatabase has just migrated the in-memory database: if the
        // "seed after migrate" hook ever fired under tests, this would not be 0.
        $this->assertSame(0, Company::count());
        $this->assertSame(0, InventoryPackage::count());
        $this->assertSame(0, ProductUnitSetting::count());
        $this->assertSame(0, ProductUnitConversion::count());
        $this->assertSame(0, Godown::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_the_migrate_hook_is_inert_when_the_event_arrives_in_a_test(): void
    {
        // Simulate the hook firing inside the test process: the
        // runningUnitTests()/environment guard must refuse to seed.
        foreach (['migrate', 'migrate:fresh', 'migrate:refresh'] as $command) {
            Event::dispatch(new CommandFinished($command, new ArrayInput([]), new NullOutput, 0));
            Event::dispatch(new CommandFinished($command, new ArrayInput([]), new NullOutput, 1));
        }

        $this->assertSame(0, InventoryPackage::count());

        // An unrelated command must never trigger seeding either.
        Event::dispatch(new CommandFinished('route:list', new ArrayInput([]), new NullOutput, 0));
        Event::dispatch(new CommandFinished('migrate:rollback', new ArrayInput([]), new NullOutput, 0));

        $this->assertSame(0, InventoryPackage::count());
    }

    // ------------------------------------------------------ unit roles

    public function test_unit_roles_explain_which_unit_each_product_is_measured_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, ProductUnitSetting::count());

        $poplin = $this->setting('POP1');
        $yarn = $this->setting('COM40');

        // fabric: metres everywhere…
        $this->assertSame('M', $poplin->stockUnit?->code);
        $this->assertSame('M', $poplin->purchaseUnit?->code);
        // …yarn: bought and stocked by weight but produced in cones.
        $this->assertSame('KG', $yarn->stockUnit?->code);
        $this->assertSame('KG', $yarn->purchaseUnit?->code);
        $this->assertSame('CONE', $yarn->productionUnit?->code);
    }

    // --------------------------------------- product-specific conversions

    public function test_product_conversions_are_the_documented_escape_hatch(): void
    {
        $this->seed(DatabaseSeeder::class);

        $poplin = $this->product('POP1');
        $converter = app(UnitConverter::class);

        // With the product: 1 roll = 45 m (an override row supplies the link).
        $this->assertSame(45.0, $converter->factor('ROLL', 'M', $poplin));
        $this->assertEqualsWithDelta(90.0, $converter->convert(2, 'ROLL', 'M', $poplin), 0.000001);
        $this->assertTrue($converter->canConvert('ROLL', 'M', $poplin));

        // Without it the packaging category still converts to nothing —
        // the override is product specific, exactly as documented.
        $this->assertFalse($converter->canConvert('ROLL', 'M'));
        $this->expectException(UnitConversionException::class);
        $converter->convert(1, 'ROLL', 'M');
    }

    public function test_conversion_factors_read_naturally_in_the_table(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, ProductUnitConversion::count());

        $yarn = $this->product('COM40');
        $baleToKg = ProductUnitConversion::query()
            ->where('product_id', $yarn->id)
            ->whereHas('fromUnit', fn ($query) => $query->where('code', 'BALE'))
            ->firstOrFail();

        $this->assertEqualsWithDelta(25.0, (float) $baleToKg->factor, 0.000001);
        $this->assertTrue($baleToKg->is_active);
        $this->assertNotEmpty($baleToKg->note);
    }

    // ------------------------------------------------- package stories

    public function test_four_package_stories_cover_the_documented_operations(): void
    {
        $this->seed(DatabaseSeeder::class);

        $service = app(PackageService::class);

        $this->assertSame(7, InventoryPackage::count());

        // statuses: 3 open, 3 closed, 1 rejected
        $this->assertSame(3, InventoryPackage::query()->where('status', InventoryPackage::STATUS_OPEN)->count());
        $this->assertSame(3, InventoryPackage::query()->where('status', InventoryPackage::STATUS_CLOSED)->count());
        $this->assertSame(1, InventoryPackage::query()->where('status', InventoryPackage::STATUS_REJECTED)->count());

        // every journal reconciles with its available quantity
        foreach (InventoryPackage::all() as $package) {
            $this->assertTrue($service->reconciles($package), "journal of {$package->package_code} does not reconcile");
        }

        // story A maths: 45.5 received − 10.25 issued + 2.5 returned − 5 offcut
        $this->assertEqualsWithDelta(
            32.75,
            InventoryPackage::query()->where('package_code', 'R-0001')->value('available_quantity'),
            0.000001,
        );

        // story B maths: split 20 + 25.5, then merged back into one 45.5 m part
        $this->assertEqualsWithDelta(
            45.5,
            InventoryPackage::query()->where('package_code', 'R-0004')->value('available_quantity'),
            0.000001,
        );

        // story C maths: a standard 25 kg bale with 5 kg issued
        $this->assertEqualsWithDelta(
            20.0,
            InventoryPackage::query()->where('package_code', 'B-0001')->value('available_quantity'),
            0.000001,
        );

        // aggregate == Σ open+closed+rejected packages of the product
        $company = Company::query()->firstOrFail();
        $poplin = $this->product('POP1');
        $this->assertEqualsWithDelta(83.25, $service->aggregateAvailable($company->id, $poplin->id), 0.000001);

        // every documented movement type now appears — including `transfer`,
        // which Phase 4 delivers when the open bale B-0001 gets its first address
        $expected = [
            PackageMovement::TYPE_RECEIPT,
            PackageMovement::TYPE_CREATE,
            PackageMovement::TYPE_PARTIAL_ISSUE,
            PackageMovement::TYPE_RETURN,
            PackageMovement::TYPE_SPLIT,
            PackageMovement::TYPE_OFFCUT,
            PackageMovement::TYPE_MERGE,
            PackageMovement::TYPE_RELABEL,
            PackageMovement::TYPE_CLOSE,
            PackageMovement::TYPE_REJECT,
            PackageMovement::TYPE_TRANSFER,
        ];

        $actual = PackageMovement::query()->distinct()->pluck('movement_type')->all();

        foreach ($expected as $type) {
            $this->assertContains($type, $actual, "movement type {$type} missing from the demo journal");
        }
    }

    public function test_the_package_story_is_attributed_to_the_root_user(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rootId = User::query()->where('username', 'root')->value('id');

        $this->assertNotNull($rootId, 'root login missing');
        $this->assertSame(
            (int) $rootId,
            (int) PackageMovement::query()->whereNotNull('user_id')->distinct()->value('user_id'),
            'every demo journal row should be attributed to the root user',
        );
        $this->assertSame(0, PackageMovement::query()->whereNull('user_id')->count());
    }

    // ------------------------------------------------ Phase 4 stock story

    public function test_stock_addresses_and_ledger_rows_tell_one_story(): void
    {
        $this->seed(DatabaseSeeder::class);

        // addresses: MAIN (A-01, A-02) + DYE (B-01)
        $this->assertSame(2, Godown::count());
        $this->assertSame(3, Location::count());

        // the still-open yarn bale now has its FIRST address — and its
        // package journal gained the `transfer` row while the ledger
        // gained the matching inward row.
        $bale = InventoryPackage::query()->where('package_code', 'B-0001')->firstOrFail();
        $this->assertNotNull($bale->godown_id);
        $this->assertSame('MAIN', Godown::query()->findOrFail($bale->godown_id)->code);
        $this->assertSame(
            1,
            PackageMovement::query()->where('package_id', $bale->id)
                ->where('movement_type', PackageMovement::TYPE_TRANSFER)->count(),
        );

        // four ledger movement types: receipt, sale, move to dyeing, correction
        $types = StockMovement::query()->distinct()->pluck('movement_type')->all();
        foreach ([StockMovement::TYPE_INWARD, StockMovement::TYPE_OUTWARD,
            StockMovement::TYPE_TRANSFER, StockMovement::TYPE_CORRECTION] as $type) {
            $this->assertContains($type, $types, "ledger movement type {$type} missing from the demo story");
        }

        // every balance on the enquiry screen equals the sum of its rows
        app(StockPostingService::class)->assertInvariants();

        // the correction explains itself, as the immutable ledger demands
        $correction = StockMovement::query()->where('movement_type', StockMovement::TYPE_CORRECTION)->sole();
        $this->assertNotEmpty($correction->reason);
        $this->assertTrue(StockMovement::query()
            ->where('movement_type', StockMovement::TYPE_INWARD)
            ->where('reference', 'GRN-204')
            ->exists(), 'the goods-receipt reference is missing from the ledger');
    }

    // ------------------------------------------------ Phase 5 purchase/GRN

    public function test_purchase_and_grn_demo_story_respects_hold_override_and_ledger_invariants(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, PurchaseOrder::count());
        $this->assertSame(1, GoodsReceipt::count());

        $po1 = PurchaseOrder::query()->where('po_number', 'PO-000001')->firstOrFail();
        $po2 = PurchaseOrder::query()->where('po_number', 'PO-000002')->firstOrFail();
        $grn1 = GoodsReceipt::query()->where('grn_number', 'GRN-000001')->firstOrFail();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po1->status);
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po2->status);
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $grn1->status);

        $company = Company::query()->firstOrFail();
        $yarn = $this->product('COM40');
        $main = Godown::query()->where('company_id', $company->id)->where('code', 'MAIN')->firstOrFail();
        $dye = Godown::query()->where('company_id', $company->id)->where('code', 'DYE')->firstOrFail();
        $rackA1 = Location::query()->where('company_id', $company->id)->where('godown_id', $main->id)->where('code', 'A-01')->firstOrFail();
        $binB1 = Location::query()->where('company_id', $company->id)->where('godown_id', $dye->id)->where('code', 'B-01')->firstOrFail();

        $stock = app(StockPostingService::class);
        $grnService = app(GoodsReceiptService::class);
        $qualityService = app(QualityService::class);

        // GRN-000001 received 65 KG COM40: 60 KG accepted (40 MAIN/A-01 + 20 DYE/B-01) and 5 KG held.
        // Plus Phase 4 posted bale B-0001 (20 KG) into MAIN/A-01, and Phase 6 Quality released 3 KG
        // from the 5 KG hold into MAIN/A-01 -> MAIN/A-01 = 63 KG, DYE/B-01 = 20 KG, total = 83 KG,
        // and 2 KG remains undecided on the Hold Workbench.
        $this->assertEqualsWithDelta(63.0, $stock->onHand($company->id, $yarn->id, null, $main->id, $rackA1->id), 0.000001);
        $this->assertEqualsWithDelta(20.0, $stock->onHand($company->id, $yarn->id, null, $dye->id, $binB1->id), 0.000001);
        $this->assertEqualsWithDelta(83.0, $stock->onHand($company->id, $yarn->id), 0.000001);
        $this->assertEqualsWithDelta(5.0, $grnService->heldStockTotal($company->id, $yarn->id), 0.000001);

        $yarnLine = $grn1->items()->where('product_id', $yarn->id)->firstOrFail();
        $this->assertEqualsWithDelta(2.0, $qualityService->remainingHold($yarnLine->id), 0.000001);
        $this->assertSame(2, QualityStandard::count());
        $this->assertSame(2, Inspection::count());
        $this->assertSame(1, QualityDisposition::count());

        // Destination override audit row attributed to root
        $rootId = (int) User::query()->where('username', 'root')->value('id');
        $overrideAudit = AuditLog::query()
            ->where('auditable_type', 'goods_receipt_allocation')
            ->where('action', 'destination_overridden')
            ->sole();
        $this->assertSame($rootId, (int) $overrideAudit->user_id);

        $stock->assertInvariants();
    }

    // ------------------------------------------------ Phase 7 formula & BOM

    public function test_formula_and_bom_demo_story_is_approved_and_explodes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->firstOrFail();

        $formula = Formula::query()
            ->where('company_id', $company->id)
            ->where('code', 'FRM-POP-CUT')
            ->firstOrFail();
        $version = $formula->versions()->firstOrFail();

        $this->assertSame(FormulaVersion::STATUS_APPROVED, $version->status);
        $this->assertNotNull($version->effective_from);
        $this->assertEqualsWithDelta(162.0, (float) $version->tests()->value('expected_result'), 0.000001);

        $summary = app(FormulaService::class)->runTests($version);
        $this->assertSame(1, $summary['total']);
        $this->assertSame(0, $summary['failed']);

        $bom = BomHeader::query()
            ->where('company_id', $company->id)
            ->where('code', 'BOM-POP1')
            ->firstOrFail();
        $bomVersion = $bom->versions()->firstOrFail();

        $this->assertSame(BomVersion::STATUS_APPROVED, $bomVersion->status);
        $this->assertSame(1, $bomVersion->items()->count());

        // 100 m of poplin needs 12 kg of yarn plus its 2% weaving allowance.
        $explosion = app(BomExplosionService::class)->explode($bomVersion, 100);
        $leaves = collect($explosion->consolidatedLeaves)->keyBy('product_code');
        $this->assertEqualsWithDelta(12.24, $leaves['COM40']['required_quantity'], 0.000001);
    }

    // ------------------------------------------------ Phase 8 sales story

    public function test_sales_demo_order_is_confirmed_and_reserves_real_stock(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->firstOrFail();
        $poplin = $this->product('POP1');

        $order = SalesOrder::query()->where('company_id', $company->id)->sole();
        $this->assertSame('SO-000001', $order->so_number);
        $this->assertSame(SalesOrder::STATUS_CONFIRMED, $order->status);

        $line = $order->items()->sole();
        $this->assertSame($poplin->id, $line->product_id);
        $this->assertEqualsWithDelta(10.0, (float) $line->stock_quantity, 0.000001);

        $allocation = SalesAllocation::query()->where('sales_order_id', $order->id)->sole();
        $this->assertSame(SalesAllocation::STATUS_ACTIVE, $allocation->status);
        $this->assertNotNull($allocation->godown_id);
        $this->assertGreaterThan(0.0, $allocation->remainingQuantity());

        // The reservation shows up in the live preview and in the ledger.
        $preview = app(SalesOrderService::class)
            ->availabilityPreview($company->id, $poplin->id);

        $this->assertEqualsWithDelta($allocation->remainingQuantity(), $preview['reserved'], 0.000001);
        $this->assertEqualsWithDelta(
            $preview['on_hand'] - $preview['reserved'],
            $preview['available'],
            0.000001,
        );

        app(StockPostingService::class)->assertInvariants();
    }

    // ------------------------------------------------ Phase 9 production story

    public function test_production_demo_order_seeds_stages_and_explodes_bom(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->firstOrFail();

        $this->assertSame(5, ProductionStage::query()->where('company_id', $company->id)->count());

        $order = ProductionOrder::query()
            ->where('company_id', $company->id)
            ->where('order_number', 'MO-000001')
            ->sole();
        $this->assertSame('MO-000001', $order->order_number);
        $this->assertSame(ProductionOrder::STATUS_IN_PROGRESS, $order->status);
        $this->assertEqualsWithDelta(50.0, (float) $order->planned_quantity, 0.000001);
        $this->assertSame(2, $order->stages()->count());
        $this->assertSame(1, $order->stages()->where('status', 'completed')->count());

        $requirement = $order->materialRequirements()->sole();
        $this->assertEqualsWithDelta(6.12, (float) $requirement->required_stock_quantity, 0.000001);
    }

    // ------------------------------------------------ Phase 10 routes & WIP

    public function test_routes_and_wip_demo_story_reconciles_to_ledger(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->firstOrFail();
        $route = ProductionRoute::query()
            ->where('company_id', $company->id)
            ->where('code', 'POP-ROUT')
            ->sole();
        $this->assertSame(5, $route->routeStages()->count());

        $order2 = ProductionOrder::query()
            ->where('company_id', $company->id)
            ->where('order_number', 'MO-000002')
            ->sole();
        $this->assertSame($route->id, $order2->production_route_id);
        $this->assertSame(ProductionOrder::STATUS_IN_PROGRESS, $order2->status);
        $this->assertSame(5, $order2->stages()->count());

        $wip = app(WipPostingService::class);
        $wip->assertInvariants();

        $summary = collect($wip->stageSummary($order2))->keyBy('name');
        $this->assertEqualsWithDelta(40.0, $summary['Weaving']['good'], 0.000001);
        $this->assertEqualsWithDelta(58.0, $summary['Dyeing']['good'], 0.000001);
        $this->assertEqualsWithDelta(2.0, $summary['Dyeing']['rejected'], 0.000001);
        $this->assertEqualsWithDelta(0.0, $summary['Dyeing']['rework'], 0.000001);

        $this->assertSame(2, ProductionStageRejection::query()->where('production_order_id', $order2->id)->count());
    }

    // ------------------------------------------------------ idempotency

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $before = [
            'settings' => ProductUnitSetting::count(),
            'conversions' => ProductUnitConversion::count(),
            'packages' => InventoryPackage::count(),
            'movements' => PackageMovement::count(),
            'godowns' => Godown::count(),
            'locations' => Location::count(),
            'stock_movements' => StockMovement::count(),
            'stock_balances' => StockBalance::count(),
            'purchase_orders' => PurchaseOrder::count(),
            'purchase_order_items' => PurchaseOrderItem::count(),
            'goods_receipts' => GoodsReceipt::count(),
            'goods_receipt_items' => GoodsReceiptItem::count(),
            'goods_receipt_allocations' => GoodsReceiptAllocation::count(),
            'goods_receipt_packages' => GoodsReceiptPackage::count(),
            'quality_standards' => QualityStandard::count(),
            'inspections' => Inspection::count(),
            'quality_dispositions' => QualityDisposition::count(),
            'formulas' => Formula::count(),
            'formula_versions' => FormulaVersion::count(),
            'bom_headers' => BomHeader::count(),
            'bom_versions' => BomVersion::count(),
            'sales_orders' => SalesOrder::count(),
            'sales_order_items' => SalesOrderItem::count(),
            'sales_allocations' => SalesAllocation::count(),
            'production_stages' => ProductionStage::count(),
            'production_orders' => ProductionOrder::count(),
            'production_routes' => ProductionRoute::count(),
            'production_stage_balances' => ProductionStageBalance::count(),
            'production_stage_entries' => ProductionStageEntry::count(),
            'production_stage_rejections' => ProductionStageRejection::count(),
            'document_sequences' => DocumentSequence::count(),
            'approval_requests' => ApprovalRequest::count(),
            'erp_notifications' => ErpNotification::count(),
            'staff' => Staff::count(),
            'staff_salaries' => StaffSalary::count(),
            'staff_expenses' => StaffExpense::count(),
            'x_business_profiles' => XBusinessProfile::count(),
            'x_retention_settings' => XRetentionSetting::count(),
            'x_document_templates' => XDocumentTemplate::count(),
            'x_dashboard_widgets' => XDashboardWidget::count(),
            'x_login_policies' => XLoginPolicy::count(),
            'x_subscription_plans' => XSubscriptionPlan::count(),
            'x_company_plans' => XCompanyPlan::count(),
            'x_ui_themes' => XUiTheme::count(),
        ];

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue($this->product('COM40')->is_active, 'COM40 must stay active after repeat DatabaseSeeder runs');

        $this->assertSame($before, [
            'settings' => ProductUnitSetting::count(),
            'conversions' => ProductUnitConversion::count(),
            'packages' => InventoryPackage::count(),
            'movements' => PackageMovement::count(),
            'godowns' => Godown::count(),
            'locations' => Location::count(),
            'stock_movements' => StockMovement::count(),
            'stock_balances' => StockBalance::count(),
            'purchase_orders' => PurchaseOrder::count(),
            'purchase_order_items' => PurchaseOrderItem::count(),
            'goods_receipts' => GoodsReceipt::count(),
            'goods_receipt_items' => GoodsReceiptItem::count(),
            'goods_receipt_allocations' => GoodsReceiptAllocation::count(),
            'goods_receipt_packages' => GoodsReceiptPackage::count(),
            'quality_standards' => QualityStandard::count(),
            'inspections' => Inspection::count(),
            'quality_dispositions' => QualityDisposition::count(),
            'formulas' => Formula::count(),
            'formula_versions' => FormulaVersion::count(),
            'bom_headers' => BomHeader::count(),
            'bom_versions' => BomVersion::count(),
            'sales_orders' => SalesOrder::count(),
            'sales_order_items' => SalesOrderItem::count(),
            'sales_allocations' => SalesAllocation::count(),
            'production_stages' => ProductionStage::count(),
            'production_orders' => ProductionOrder::count(),
            'production_routes' => ProductionRoute::count(),
            'production_stage_balances' => ProductionStageBalance::count(),
            'production_stage_entries' => ProductionStageEntry::count(),
            'production_stage_rejections' => ProductionStageRejection::count(),
            'document_sequences' => DocumentSequence::count(),
            'approval_requests' => ApprovalRequest::count(),
            'erp_notifications' => ErpNotification::count(),
            'staff' => Staff::count(),
            'staff_salaries' => StaffSalary::count(),
            'staff_expenses' => StaffExpense::count(),
            'x_business_profiles' => XBusinessProfile::count(),
            'x_retention_settings' => XRetentionSetting::count(),
            'x_document_templates' => XDocumentTemplate::count(),
            'x_dashboard_widgets' => XDashboardWidget::count(),
            'x_login_policies' => XLoginPolicy::count(),
            'x_subscription_plans' => XSubscriptionPlan::count(),
            'x_company_plans' => XCompanyPlan::count(),
            'x_ui_themes' => XUiTheme::count(),
        ]);
    }

    // ---------------------------------------------------------- helpers

    private function product(string $code): Product
    {
        return Product::query()->where('code', $code)->firstOrFail();
    }

    private function setting(string $productCode): ProductUnitSetting
    {
        return ProductUnitSetting::query()
            ->where('product_id', $this->product($productCode)->id)
            ->firstOrFail();
    }
}
