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

namespace Database\Seeders;

use App\Models\ApprovalRequest;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\Formula;
use App\Models\FormulaType;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\SalesOrder;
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
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bom\BomService;
use App\Support\Controls\ApprovalService;
use App\Support\Controls\NotificationService;
use App\Support\Formula\FormulaService;
use App\Support\Inventory\PackageStockBridge;
use App\Support\Inventory\StockPostingService;
use App\Support\Production\ProductionOrderService;
use App\Support\Purchase\GoodsReceiptService;
use App\Support\Purchase\PurchaseOrderService;
use App\Support\Quality\QualityService;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesOrderService;
use App\Support\Units\PackageService;
use App\Support\Wip\WipPostingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Understandable dummy data for the units & packaging tables (PLAN Phase 3).
 *
 * WHY THIS EXISTS: the Phase 3 migrations create an empty but abstract schema
 * (unit roles, product-specific conversions, packages, an append-only
 * journal). Raw rows nobody can explain are useless for learning the data
 * model, so every row seeded here tells a small, realistic textile story that
 * can be read off the UI and the tables directly:
 *
 *  - product unit roles — a fabric measured in metres, yarn bought in kilos
 *    but produced in cones (doc §6.1 "different purchase, stock, sales and
 *    production units"),
 *  - product-specific conversions — the ONLY legal kg↔m style escape hatch
 *    (1 roll of POP1 ≈ 45 m, 1 bale of COM40 = 25 kg, doc §6.2),
 *  - four package stories covering almost every doc §6.4 operation:
 *      A. a 45.5 m roll is received (receipt), partially issued (10.25 m for
 *         SO-114), 2.5 m comes back (return), 5 m is cut off as an offcut
 *         package (offcut + relabel), the roll is then sealed (close),
 *      B. a second 45.5 m roll is split into two parts (split) and the parts
 *         are merged back together (merge) — the parent is closed,
 *      C. a STANDARD 25 kg yarn bale with 5 kg issued (partial_issue) —
 *         standard vs variable quantity in one screen,
 *      D. an inbound Oxford roll is rejected for water damage (reject).
 *
 *  - Phase 4 stock (doc §7): two godowns with bins (MAIN "Main Store" with
 *    racks A-01/A-02, DYE "Dyeing Store" with bin B-01) upserted by their
 *    code, and one append-only ledger story — the still-open yarn bale
 *    B-0001 receives its FIRST address (posting an inward row + the package
 *    journal's `transfer` row, so every documented package movement type now
 *    appears), then loose fabric stock: receipt of 91 m at MAIN → 30 m issued
 *    for SO-114 → 45.5 m transferred to DYE → a −0.5 m correction with a
 *    reason (cut loss found during inspection). Every balance on the stock
 *    enquiry screen is therefore the sum of rows you can read in the journal.
 *
 * IDEMPOTENT (rule R3): unit roles, product conversions and addresses upsert
 * by their natural key; the package story is written exactly once (guarded on
 * an empty `inventory_packages` table) because replaying journal operations
 * would double every quantity; the ledger story likewise runs only while
 * `stock_movements` is empty (the ledger is append-only — replaying it would
 * invent stock). Re-running is therefore always safe and never changes what
 * a previous run created.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('is_active', true)->orderBy('id')->first()
            ?? Company::query()->orderBy('id')->first();

        if ($company === null) {
            $this->command?->warn('DemoDataSeeder: no company yet — run the full seed (`php artisan db:seed`) first.');

            return;
        }

        if (($units = $this->units()) === null) {
            $this->command?->warn('DemoDataSeeder: unit catalogue missing — run the full seed (`php artisan db:seed`) first.');

            return;
        }

        $this->seedUnitRoles($company, $units);
        $this->seedProductConversions($company, $units);
        $this->seedPackageStories($company, $units);
        $this->seedStockAddresses($company);
        $this->seedStockLedger($company);
        $this->seedPurchaseAndGrn($company);
        $this->seedQuality($company, $units);
        $this->seedFormulasAndBom($company, $units);
        $this->seedSales($company);
        $this->seedProduction($company);
        $this->seedRoutesAndWip($company);
        $this->seedControlsAndReports($company);
        $this->seedPlatformAndStudioDefaults($company);
        $this->seedStaffDemo($company);
    }

    /**
     * Doc §7 stock addresses: `updateOrCreate` by (company, code) so a re-run
     * adds no rows and the ledger below always finds the same two godowns.
     */
    private function seedStockAddresses(Company $company): void
    {
        $addresses = [
            ['code' => 'MAIN', 'name' => 'Main Store', 'locations' => [
                ['code' => 'A-01', 'name' => 'Rack A1 — greige'],
                ['code' => 'A-02', 'name' => 'Rack A2 — finished'],
            ]],
            ['code' => 'DYE', 'name' => 'Dyeing Store', 'locations' => [
                ['code' => 'B-01', 'name' => 'Bin B1 — in process'],
            ]],
        ];

        $godowns = 0;
        $locations = 0;

        foreach ($addresses as $address) {
            $godown = Godown::updateOrCreate(
                ['company_id' => $company->id, 'code' => $address['code']],
                ['name' => $address['name'], 'is_active' => true],
            );
            $godowns++;

            foreach ($address['locations'] as $bin) {
                Location::updateOrCreate(
                    ['company_id' => $company->id, 'godown_id' => $godown->id, 'code' => $bin['code']],
                    ['name' => $bin['name'], 'is_active' => true],
                );
                $locations++;
            }
        }

        $this->command?->info("Stock addresses (doc §7): {$godowns} godowns with {$locations} bins — MAIN (A-01/A-02) and DYE (B-01).");
    }

    /**
     * The Phase 4 ledger story. Runs at most once — `stock_movements` is
     * append-only, so replaying it would invent stock out of nothing.
     */
    private function seedStockLedger(Company $company): void
    {
        if (StockMovement::query()->count() > 0) {
            $this->command?->info('Stock ledger: rows already present — append-only story left untouched.');

            return;
        }

        $rootId = User::query()->where('username', RootUserSeeder::USERNAME)->value('id');
        $stock = app(StockPostingService::class);
        $main = Godown::query()->where('company_id', $company->id)->where('code', 'MAIN')->first();
        $dye = Godown::query()->where('company_id', $company->id)->where('code', 'DYE')->first();
        $rackA1 = Location::query()->where('company_id', $company->id)->where('code', 'A-01')->first();

        if ($main === null || $dye === null) {
            $this->command?->warn('DemoDataSeeder: stock addresses missing — ledger story skipped.');

            return;
        }

        // (a) the open yarn bale gets its FIRST address: one inward row in
        //     the ledger plus the package journal's `transfer` entry.
        $bale = InventoryPackage::query()
            ->where('company_id', $company->id)
            ->where('package_code', 'B-0001')
            ->first();

        if ($bale !== null && $bale->godown_id === null && $bale->status === InventoryPackage::STATUS_OPEN) {
            app(PackageStockBridge::class)->address($bale, $main->id, $rackA1?->id, $rootId, 'First demo addressing');
        }

        // (b) loose fabric stock: receipt → sale → move to dyeing → correction.
        $poplin = $this->product($company, 'POP1');

        if ($poplin === null) {
            $this->command?->warn('DemoDataSeeder: demo products missing — ledger story skipped.');

            return;
        }

        $stock->receive([
            'company_id' => $company->id,
            'product_id' => $poplin->id,
            'godown_id' => $main->id,
            'location_id' => $rackA1?->id,
            'quantity' => 91,
            'reference' => 'GRN-204',
            'note' => 'Two standard 45.5 m rolls of Cotton Poplin',
            'user_id' => $rootId,
        ]);

        $stock->issue([
            'company_id' => $company->id,
            'product_id' => $poplin->id,
            'godown_id' => $main->id,
            'location_id' => $rackA1?->id,
            'quantity' => 30,
            'reference' => 'SO-114',
            'user_id' => $rootId,
        ]);

        $stock->transfer([
            'company_id' => $company->id,
            'product_id' => $poplin->id,
            'from_godown_id' => $main->id,
            'from_location_id' => $rackA1?->id,
            'to_godown_id' => $dye->id,
            'quantity' => 45.5,
            'reference' => 'DYE-07',
            'note' => 'Sent for dyeing',
            'user_id' => $rootId,
        ]);

        $stock->post([
            'company_id' => $company->id,
            'movement_type' => StockMovement::TYPE_CORRECTION,
            'product_id' => $poplin->id,
            'godown_id' => $main->id,
            'location_id' => $rackA1?->id,
            'quantity' => -0.5,
            'reason' => 'Cut loss found during inspection',
            'user_id' => $rootId,
        ]);

        $this->reportLedger();
    }

    /** One understandable summary line: rows + types + what the story shows. */
    private function reportLedger(): void
    {
        $rows = StockMovement::query()->count();
        $balances = StockBalance::query()->count();
        $types = StockMovement::query()
            ->distinct()
            ->orderBy('movement_type')
            ->pluck('movement_type')
            ->map(fn (string $type) => str_replace('_', ' ', $type))
            ->implode(', ');

        $this->command?->info("Stock ledger: {$rows} movement rows → {$balances} balance(s). Types: {$types}.");
    }

    /**
     * Phase 5 purchase & GRN story (doc §7.1–§7.5): loose-stock PO/GRN flow
     * so existing package counts stay intact. Runs at most once (`purchase_orders`
     * empty).
     */
    private function seedPurchaseAndGrn(Company $company): void
    {
        $yarn = $this->product($company, 'COM40');

        // MasterSeeder sets COM40 is_active => false; keep it active across
        // repeated db:seed runs so PO-000001 / PO-000002 remain transactable.
        if ($yarn !== null && ! $yarn->is_active) {
            $yarn->forceFill(['is_active' => true])->save();
        }

        if (PurchaseOrder::query()->count() > 0) {
            $this->command?->info('Purchase & GRN: orders already present — demo story left untouched.');

            return;
        }

        $root = User::query()->where('username', RootUserSeeder::USERNAME)->first();
        $sup1 = Supplier::query()->where('company_id', $company->id)->where('code', 'SUP-001')->first();
        $sup2 = Supplier::query()->where('company_id', $company->id)->where('code', 'SUP-002')->first();
        $poplin = $this->product($company, 'POP1');
        $oxford = $this->product($company, 'OXF1');
        $main = Godown::query()->where('company_id', $company->id)->where('code', 'MAIN')->first();
        $dye = Godown::query()->where('company_id', $company->id)->where('code', 'DYE')->first();
        $rackA1 = Location::query()->where('company_id', $company->id)->where('godown_id', $main?->id)->where('code', 'A-01')->first();
        $rackA2 = Location::query()->where('company_id', $company->id)->where('godown_id', $main?->id)->where('code', 'A-02')->first();
        $binB1 = Location::query()->where('company_id', $company->id)->where('godown_id', $dye?->id)->where('code', 'B-01')->first();
        $kg = Unit::query()->where('code', 'KG')->first();
        $m = Unit::query()->where('code', 'M')->first();

        if (
            $root === null || $sup1 === null || $sup2 === null
            || $yarn === null || $poplin === null
            || $main === null || $dye === null
            || $kg === null || $m === null
        ) {
            $this->command?->warn('DemoDataSeeder: purchase prerequisites missing — Phase 5 story skipped.');

            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            $poService = app(PurchaseOrderService::class);
            $grnService = app(GoodsReceiptService::class);

            // PO-000001: partially received via GRN-000001
            $po1 = $poService->create([
                'company_id' => $company->id,
                'po_number' => 'PO-000001',
                'supplier_id' => $sup1->id,
                'order_date' => '2026-12-06',
                'expected_date' => '2026-12-12',
                'reference' => 'REQ-DEMO-01',
                'notes' => 'Mixed yarn & fabric purchase order (partial receipt demo)',
                'items' => [
                    [
                        'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                        'product_id' => $yarn->id,
                        'unit_id' => $kg->id,
                        'ordered_quantity' => 100,
                        'target_godown_id' => $main->id,
                        'target_location_id' => $rackA1?->id,
                        'specifications' => '40s combed ring spun yarn',
                    ],
                    [
                        'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                        'product_id' => $poplin->id,
                        'unit_id' => $m->id,
                        'ordered_quantity' => 90,
                        'target_godown_id' => $main->id,
                        'target_location_id' => $rackA2?->id,
                        'specifications' => 'Cotton poplin finished lot',
                    ],
                ],
            ], $root);
            $po1 = $poService->approve($po1, $root);

            $yarnLine = $po1->items->firstWhere('product_id', $yarn->id);
            $poplinLine = $po1->items->firstWhere('product_id', $poplin->id);

            $grn1 = $grnService->createDraft([
                'company_id' => $company->id,
                'grn_number' => 'GRN-000001',
                'purchase_order_id' => $po1->id,
                'supplier_id' => $sup1->id,
                'receipt_date' => '2026-12-06',
                'supplier_challan_no' => 'CH-2026-401',
                'vehicle_no' => 'TN-39-AB-1042',
                'notes' => 'Partial lot with split allocation, destination override, and 5 kg QA hold',
                'items' => [
                    [
                        'purchase_order_item_id' => $yarnLine->id,
                        'unit_id' => $kg->id,
                        'received_quantity' => 65,
                        'accepted_quantity' => 60,
                        'held_quantity' => 5,
                        'rejected_quantity' => 0,
                        'hold_reason' => 'Moisture check on cone lot',
                        'allocations' => [
                            [
                                'godown_id' => $main->id,
                                'location_id' => $rackA1?->id,
                                'quantity' => 40,
                            ],
                            [
                                'godown_id' => $dye->id,
                                'location_id' => $binB1?->id,
                                'quantity' => 20,
                                'override_reason' => 'Urgent pre-treatment dyeing batch',
                            ],
                        ],
                    ],
                    [
                        'purchase_order_item_id' => $poplinLine->id,
                        'unit_id' => $m->id,
                        'received_quantity' => 45,
                        'accepted_quantity' => 45,
                        'held_quantity' => 0,
                        'rejected_quantity' => 0,
                        'allocations' => [
                            [
                                'godown_id' => $main->id,
                                'location_id' => $rackA2?->id,
                                'quantity' => 45,
                            ],
                        ],
                    ],
                ],
            ], $root);
            $grnService->post($grn1, $root);

            // PO-000002: approved & open for immediate GRN testing in the UI
            $po2 = $poService->create([
                'company_id' => $company->id,
                'po_number' => 'PO-000002',
                'supplier_id' => $sup2->id,
                'order_date' => '2026-12-06',
                'expected_date' => '2026-12-14',
                'reference' => 'REQ-DEMO-02',
                'notes' => 'Approved order awaiting goods receipt',
                'items' => [
                    [
                        'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                        'product_id' => ($oxford ?? $poplin)->id,
                        'unit_id' => $m->id,
                        'ordered_quantity' => 120,
                        'target_godown_id' => $main->id,
                        'target_location_id' => $rackA2?->id,
                    ],
                    [
                        'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                        'product_id' => $yarn->id,
                        'unit_id' => $kg->id,
                        'ordered_quantity' => 50,
                        'target_godown_id' => $main->id,
                        'target_location_id' => $rackA1?->id,
                    ],
                ],
            ], $root);
            $poService->approve($po2, $root);
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $orders = PurchaseOrder::query()->count();
        $grns = GoodsReceipt::query()->count();
        $this->command?->info("Purchase & GRN (doc §7): {$orders} PO(s) (PO-000001 partially received, PO-000002 approved) and {$grns} posted GRN (GRN-000001 with 5 kg QA hold & override audit).");
    }

    /**
     * Phase 6 Quality story (doc §7.5): two standards (product-scoped yarn check
     * + general incoming check), two completed inspections on GRN-000001, and
     * a partial 3 kg release from the 5 kg COM40 hold (leaving 2 kg remaining on
     * the Hold Workbench for live UI testing).
     *
     * @param  array<string, Unit>  $units
     */
    private function seedQuality(Company $company, array $units): void
    {
        if (Inspection::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $root = User::query()->where('username', 'root')->first()
            ?? User::query()->orderBy('id')->first();
        $grn1 = GoodsReceipt::query()->where('company_id', $company->id)->where('grn_number', 'GRN-000001')->first();
        $yarn = Product::query()->where('company_id', $company->id)->where('code', 'COM40')->first();
        $poplin = Product::query()->where('company_id', $company->id)->where('code', 'POP1')->first();

        if ($root === null || $grn1 === null || $yarn === null || $poplin === null) {
            return;
        }

        $yarnLine = GoodsReceiptItem::query()
            ->where('goods_receipt_id', $grn1->id)
            ->where('product_id', $yarn->id)
            ->first();
        $poplinLine = GoodsReceiptItem::query()
            ->where('goods_receipt_id', $grn1->id)
            ->where('product_id', $poplin->id)
            ->first();

        if ($yarnLine === null || $poplinLine === null) {
            return;
        }

        $main = Godown::query()->where('company_id', $company->id)->where('code', 'MAIN')->first();
        $rackA1 = $main?->locations()->where('code', 'A-01')->first();
        $percent = Unit::query()->where('code', 'PCT')->first();

        $yarnStandard = QualityStandard::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'QS-YRN-IN'],
            [
                'name' => 'Incoming Yarn Moisture & Cone Check',
                'applies_to' => QualityStandard::APPLIES_PRODUCT,
                'product_id' => $yarn->id,
                'inspection_stage' => QualityStandard::STAGE_RECEIPT,
                'is_active' => true,
            ],
        );

        $moisture = QualityCriterion::updateOrCreate(
            ['quality_standard_id' => $yarnStandard->id, 'name' => 'Moisture %'],
            [
                'company_id' => $company->id,
                'data_type' => QualityCriterion::TYPE_DECIMAL,
                'unit_id' => $percent?->id,
                'min_value' => 0,
                'max_value' => 8.5,
                'is_mandatory' => true,
                'sort_order' => 1,
            ],
        );

        $coneCheck = QualityCriterion::updateOrCreate(
            ['quality_standard_id' => $yarnStandard->id, 'name' => 'Cone & Shade Integrity'],
            [
                'company_id' => $company->id,
                'data_type' => QualityCriterion::TYPE_TEXT,
                'is_mandatory' => true,
                'sort_order' => 2,
            ],
        );

        $fabricStandard = QualityStandard::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'QS-FAB-IN'],
            [
                'name' => 'Incoming Fabric Visual Check',
                'applies_to' => QualityStandard::APPLIES_ALL,
                'inspection_stage' => QualityStandard::STAGE_RECEIPT,
                'is_active' => true,
            ],
        );

        $fabricVisual = QualityCriterion::updateOrCreate(
            ['quality_standard_id' => $fabricStandard->id, 'name' => 'Selvedge & Weave Uniform'],
            [
                'company_id' => $company->id,
                'data_type' => QualityCriterion::TYPE_BOOLEAN,
                'is_mandatory' => true,
                'sort_order' => 1,
            ],
        );

        $qualityService = app(QualityService::class);

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            // INS-000001: 5 kg COM40 held on GRN-000001 -> failed moisture band -> hold
            $ins1 = Inspection::create([
                'company_id' => $company->id,
                'inspection_number' => 'INS-000001',
                'quality_standard_id' => $yarnStandard->id,
                'inspection_stage' => QualityStandard::STAGE_RECEIPT,
                'goods_receipt_id' => $grn1->id,
                'goods_receipt_item_id' => $yarnLine->id,
                'product_id' => $yarn->id,
                'inspected_quantity' => 5,
                'unit_id' => $units['KG']->id,
                'status' => Inspection::STATUS_DRAFT,
                'result' => Inspection::RESULT_PENDING,
                'inspected_by' => $root->id,
                'inspected_at' => now(),
            ]);

            $qualityService->saveResults($ins1, [
                ['quality_criterion_id' => $moisture->id, 'measured_value' => 9.4, 'note' => 'Outer cones damp'],
                ['quality_criterion_id' => $coneCheck->id, 'measured_text' => 'Cones intact, slight surface dampness'],
            ], $root);

            $ins1 = $qualityService->complete($ins1, [
                'result' => Inspection::RESULT_HOLD,
                'accepted_quantity' => 0,
                'rejected_quantity' => 0,
                'held_quantity' => 5,
                'defect_summary' => 'Moisture 9.4% exceeds 8.5% limit on outer cones',
            ], $root);

            // Release 3 kg of the 5 kg hold into MAIN / A-01, leaving 2 kg remaining on Hold Workbench
            if ($main !== null) {
                $qualityService->disposition($yarnLine, [
                    'inspection_id' => $ins1->id,
                    'disposition' => QualityDisposition::DISPOSITION_RELEASE,
                    'quantity' => 3,
                    'godown_id' => $main->id,
                    'location_id' => $rackA1?->id,
                    'reason' => 'Inner cones passed re-check after 24h conditioning',
                ], $root);
            }

            // INS-000002: 45 m POP1 accepted on GRN-000001 -> pass
            $ins2 = Inspection::create([
                'company_id' => $company->id,
                'inspection_number' => 'INS-000002',
                'quality_standard_id' => $fabricStandard->id,
                'inspection_stage' => QualityStandard::STAGE_RECEIPT,
                'goods_receipt_id' => $grn1->id,
                'goods_receipt_item_id' => $poplinLine->id,
                'product_id' => $poplin->id,
                'inspected_quantity' => 45,
                'unit_id' => $units['M']->id,
                'status' => Inspection::STATUS_DRAFT,
                'result' => Inspection::RESULT_PENDING,
                'inspected_by' => $root->id,
                'inspected_at' => now(),
            ]);

            $qualityService->saveResults($ins2, [
                ['quality_criterion_id' => $fabricVisual->id, 'measured_text' => 'yes', 'note' => 'Clean weave'],
            ], $root);

            $qualityService->complete($ins2, [
                'result' => Inspection::RESULT_PASS,
                'accepted_quantity' => 45,
                'rejected_quantity' => 0,
                'held_quantity' => 0,
            ], $root);
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Quality (doc §7.5): 2 standards, 2 completed inspections (INS-000001 hold / INS-000002 pass), 3 kg released from 5 kg hold (2 kg remaining).');
    }

    /**
     * Phase 7 Formula & BOM story (doc §9.4): a consumption formula with one
     * stored, passing test case and an approved version (so the preview and
     * test-runner screens have something to compute), plus a single-component
     * BOM that is linked to that product and approved — 100 m of poplin needs
     * 12 kg of 40s yarn plus a 2% weaving allowance.
     *
     * @param  array<string, Unit>  $units
     */
    private function seedFormulasAndBom(Company $company, array $units): void
    {
        if (Formula::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $root = User::query()->where('username', 'root')->first()
            ?? User::query()->orderBy('id')->first();
        $poplin = Product::query()->where('company_id', $company->id)->where('code', 'POP1')->first();
        $yarn = Product::query()->where('company_id', $company->id)->where('code', 'COM40')->first();

        if ($root === null || $poplin === null || $yarn === null) {
            return;
        }

        $type = FormulaType::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'CONS'],
            [
                'name' => 'Consumption',
                'description' => 'Material consumed per unit of output',
                'is_active' => true,
            ],
        );

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            $formulaService = app(FormulaService::class);

            $formula = $formulaService->createFormula([
                'company_id' => $company->id,
                'formula_type_id' => $type->id,
                'product_id' => $poplin->id,
                'code' => 'FRM-POP-CUT',
                'name' => 'Poplin cutting consumption per shirt',
                'description' => 'Metres of 40s poplin needed for qty shirt panels, including an 8% cutting allowance.',
                'expression' => 'qty * length_m * 1.08',
                'output_unit_id' => $units['M']->id,
                'precision' => 4,
                'variables' => [
                    ['code' => 'qty', 'label' => 'Panels', 'data_type' => 'decimal', 'min_value' => 1],
                    ['code' => 'length_m', 'label' => 'Panel length (m)', 'data_type' => 'decimal', 'unit_id' => $units['M']->id, 'min_value' => 0.1],
                ],
                'tests' => [
                    [
                        'name' => '100 panels of 1.5 m',
                        'inputs_json' => ['qty' => 100, 'length_m' => 1.5],
                        'expected_result' => 162,
                    ],
                ],
                'change_notes' => 'Initial cutting consumption standard',
            ], $root);

            $formulaService->approve($formula->versions()->firstOrFail(), $root, now()->startOfDay()->toDateString());

            $bomService = app(BomService::class);

            $bom = $bomService->createBom([
                'company_id' => $company->id,
                'code' => 'BOM-POP1',
                'name' => 'Cotton Poplin 40s — greige fabric',
                'description' => '100 m of greige poplin woven from 40s combed yarn.',
                'product_id' => $poplin->id,
                'base_quantity' => 100,
                'yield_unit_id' => $units['M']->id,
                'items' => [
                    [
                        'component_product_id' => $yarn->id,
                        'quantity_mode' => 'fixed',
                        'fixed_quantity' => 12,
                        'unit_id' => $units['KG']->id,
                        'wastage_pct' => 2,
                        'stage_hint' => 'Weaving',
                        'notes' => '12 kg of 40s combed yarn per 100 m, plus 2% weaving waste',
                    ],
                ],
                'change_notes' => 'Initial weaving bill of materials',
            ], $root);

            $bomService->approve($bom->versions()->firstOrFail(), $root, now()->startOfDay()->toDateString());
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Formula & BOM (doc §9.4): FRM-POP-CUT v1 approved (test 100 panels × 1.5 m = 162 m) and BOM-POP1 v1 approved (100 m poplin = 12 kg COM40 + 2%).');
    }

    /**
     * Doc §10.1 sales story: one confirmed customer order with stock reserved
     * at a real address, so the availability screen reads `on-hand − reserved`
     * and is not all zeros on a fresh install.
     *
     * Written through SalesOrderService/SalesAllocationService (never raw
     * inserts) so the reserve movement lands in the ledger and every balance
     * keeps reconciling. Allocation falls back to whichever address actually
     * holds stock, because the earlier stock story decides that.
     */
    private function seedSales(Company $company): void
    {
        if (SalesOrder::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $root = User::query()->where('username', 'root')->first()
            ?? User::query()->orderBy('id')->first();
        $poplin = Product::query()->where('company_id', $company->id)->where('code', 'POP1')->first();
        $customer = Customer::query()->where('company_id', $company->id)->where('code', 'CUS-001')->first()
            ?? Customer::query()->where('company_id', $company->id)->where('is_active', true)->orderBy('id')->first();
        $unit = Unit::query()->where('code', 'M')->first();

        if ($root === null || $poplin === null || $customer === null || $unit === null) {
            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            $orders = app(SalesOrderService::class);

            $order = $orders->create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'customer_po_no' => 'ANK/2026/118',
                'order_date' => now()->startOfDay()->toDateString(),
                'requested_delivery_date' => now()->addDays(10)->startOfDay()->toDateString(),
                'notes' => 'First demo delivery: 10 m of 40s poplin for the Anand Knits sampling room.',
                'items' => [
                    [
                        'product_id' => $poplin->id,
                        'unit_id' => $unit->id,
                        'ordered_quantity' => 10,
                        'instructions' => 'Rolled, not folded',
                    ],
                ],
            ], $root);

            $orders->confirm($order, $root);

            $preview = $orders->availabilityPreview($company->id, $poplin->id);
            $address = collect($preview['addresses'])->sortByDesc('available')->first();
            $reservable = $address === null ? 0.0 : min(10.0, (float) $address['available']);

            if ($address !== null && $reservable > 0) {
                app(SalesAllocationService::class)->allocate($order->items()->firstOrFail(), [
                    'godown_id' => $address['godown_id'],
                    'location_id' => $address['location_id'],
                    'quantity' => $reservable,
                    'note' => 'Reserved for the first Anand Knits delivery',
                ], $root);
            }
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Sales (doc §10.1): SO-000001 confirmed for '.$customer->name.' — 10 m POP1 with the reservable part allocated, so availability reads on-hand − reserved.');
    }

    /**
     * Phase 9 manufacturing story (doc §11): configure WEAV / FIN stages and
     * start MO-000001 (50 m greige poplin from BOM-POP1 -> 6.12 kg COM40
     * requirement, Weaving stage completed, Finishing pending) so the floor
     * screens open with live data without disturbing earlier stock balances.
     */
    private function seedProduction(Company $company): void
    {
        if (ProductionOrder::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $root = User::query()->where('username', RootUserSeeder::USERNAME)->first()
            ?? User::query()->orderBy('id')->first();
        $poplin = Product::query()->where('company_id', $company->id)->where('code', 'POP1')->first();
        $unit = Unit::query()->where('code', 'M')->first();

        if ($root === null || $poplin === null || $unit === null) {
            return;
        }

        ProductionStage::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'WEAV'],
            ['name' => 'Weaving', 'sort_order' => 10, 'is_active' => true],
        );

        ProductionStage::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'FIN'],
            ['name' => 'Finishing', 'sort_order' => 20, 'is_active' => true],
        );

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            $service = app(ProductionOrderService::class);

            $order = $service->create([
                'company_id' => $company->id,
                'order_number' => 'MO-000001',
                'product_id' => $poplin->id,
                'method' => ProductionOrder::METHOD_STOCK_BASED,
                'planned_quantity' => 50,
                'stock_unit_id' => $unit->id,
                'notes' => 'Demo weaving batch from BOM-POP1 (50 m greige poplin).',
            ], $root);

            $order = $service->start($order, $root);
            $weavingStage = $order->stages()->orderBy('sort_order')->first();

            if ($weavingStage !== null) {
                $service->completeStage($order, $weavingStage, $root);
            }
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Production (doc §11): 2 stages (WEAV/FIN) and MO-000001 in progress (50 m POP1, BOM-POP1 exploded to 6.12 kg COM40).');
    }

    /**
     * Phase 10 Routes & WIP story (doc §12): configure POP-ROUT (Weave -> Dye
     * -> Finish -> Inspect -> Pack), start MO-000002 (100 m POP1) on that
     * route, transfer 60 m WEAV -> DYE, send 5 m through rework and back to
     * good, and hold 2 m as an open rejection on the Rejection Workbench.
     */
    private function seedRoutesAndWip(Company $company): void
    {
        if (ProductionRoute::query()->where('company_id', $company->id)->where('code', 'POP-ROUT')->exists()) {
            return;
        }

        $root = User::query()->where('username', RootUserSeeder::USERNAME)->first()
            ?? User::query()->orderBy('id')->first();
        $poplin = Product::query()->where('company_id', $company->id)->where('code', 'POP1')->first();
        $unit = Unit::query()->where('code', 'M')->first();

        if ($root === null || $poplin === null || $unit === null) {
            return;
        }

        $stageDefs = [
            ['code' => 'WEAV', 'name' => 'Weaving', 'sort_order' => 10],
            ['code' => 'DYE', 'name' => 'Dyeing', 'sort_order' => 20],
            ['code' => 'FIN', 'name' => 'Finishing', 'sort_order' => 30],
            ['code' => 'INSP', 'name' => 'Inspection', 'sort_order' => 40],
            ['code' => 'PACK', 'name' => 'Packing', 'sort_order' => 50],
        ];

        $stages = [];
        foreach ($stageDefs as $def) {
            $stages[$def['code']] = ProductionStage::updateOrCreate(
                ['company_id' => $company->id, 'code' => $def['code']],
                ['name' => $def['name'], 'sort_order' => $def['sort_order'], 'is_active' => true],
            );
        }

        $route = ProductionRoute::create([
            'company_id' => $company->id,
            'code' => 'POP-ROUT',
            'name' => 'Poplin Full Mill Route',
            'description' => 'Standard 5-stage poplin route: Weave → Dye → Finish → Inspect → Pack.',
            'applies_to' => ProductionRoute::APPLIES_PRODUCT,
            'product_id' => $poplin->id,
            'is_default' => true,
            'is_active' => true,
            'created_by' => $root->id,
        ]);

        $prevRouteStage = null;
        foreach ($stageDefs as $def) {
            $prevRouteStage = ProductionRouteStage::create([
                'company_id' => $company->id,
                'production_route_id' => $route->id,
                'production_stage_id' => $stages[$def['code']]->id,
                'sort_order' => $def['sort_order'],
                'depends_on_route_stage_id' => $prevRouteStage?->id,
                'work_instructions' => "{$def['name']} standard SOP for Cotton Poplin 40s.",
                'input_unit_id' => $unit->id,
                'output_unit_id' => $unit->id,
                'allows_partial' => true,
                'allows_rework' => true,
                'is_active' => true,
            ]);
        }

        $orderService = app(ProductionOrderService::class);
        $wipService = app(WipPostingService::class);
        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            $order2 = $orderService->create([
                'company_id' => $company->id,
                'order_number' => 'MO-000002',
                'product_id' => $poplin->id,
                'production_route_id' => $route->id,
                'method' => ProductionOrder::METHOD_STOCK_BASED,
                'planned_quantity' => 100,
                'stock_unit_id' => $unit->id,
                'notes' => 'Demo routed WIP batch on POP-ROUT (100 m POP1).',
            ], $root);

            $order2 = $orderService->start($order2, $root);
            $orderStages = $order2->stages()->orderBy('sort_order')->get()->keyBy('name');
            $weavStage = $orderStages->get('Weaving');
            $dyeStage = $orderStages->get('Dyeing');

            if ($weavStage !== null && $dyeStage !== null) {
                $wipService->transfer($order2, $weavStage, $dyeStage, 60, [
                    'user_id' => $root->id,
                    'reason' => 'First 60 m woven batch moved to Dyeing',
                ]);

                $rework = $wipService->rework($order2, $dyeStage, 5, 'Shade variation on 5 m roll edge', [
                    'user_id' => $root->id,
                ]);
                $wipService->sendReworkBack($order2, $rework, $dyeStage, [
                    'user_id' => $root->id,
                    'reason' => 'Re-dyed 5 m passed shade check',
                ]);

                $wipService->reject($order2, $dyeStage, 2, 'Selvedge tear on 2 m tail', [
                    'user_id' => $root->id,
                ]);
            }
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Routes & WIP (doc §12): POP-ROUT (5 stages) bound to MO-000002 (40 m WEAV, 58 m good + 2 m rejected at DYE).');
    }

    /**
     * Phase 11 Controls & Reports story (doc §13): document sequences for core
     * modules, one pending approval request on PO-000002, and a QA-hold alert
     * notification so the Approvals queue, Settings, and Notifications screens
     * open with live data.
     */
    private function seedControlsAndReports(Company $company): void
    {
        $sequences = [
            ['document_type' => 'purchase_order', 'prefix' => 'PO-', 'next_number' => 3],
            ['document_type' => 'goods_receipt', 'prefix' => 'GRN-', 'next_number' => 2],
            ['document_type' => 'sales_order', 'prefix' => 'SO-', 'next_number' => 2],
            ['document_type' => 'production_order', 'prefix' => 'MO-', 'next_number' => 3],
            ['document_type' => 'inspection', 'prefix' => 'INS-', 'next_number' => 3],
        ];

        foreach ($sequences as $seq) {
            DocumentSequence::updateOrCreate(
                ['company_id' => $company->id, 'document_type' => $seq['document_type']],
                ['prefix' => $seq['prefix'], 'next_number' => $seq['next_number'], 'padding' => 6, 'is_active' => true],
            );
        }

        if (ApprovalRequest::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $root = User::query()->where('username', RootUserSeeder::USERNAME)->first()
            ?? User::query()->orderBy('id')->first();
        $po2 = PurchaseOrder::query()->where('company_id', $company->id)->where('po_number', 'PO-000002')->first();

        if ($root === null || $po2 === null) {
            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($root);

        try {
            app(ApprovalService::class)->submit(
                $po2,
                'purchase',
                'Sign-off for PO-000002 (120 m OXF1 + 50 kg COM40)',
                $root,
                'Awaiting final dispatch/receiving clearance.',
            );

            app(NotificationService::class)->notify(
                $company->id,
                $root->id,
                'quality_hold',
                'QA hold remaining: 2 kg COM40 on GRN-000001',
                'Visit Quality → Hold workbench to release, rework, or reject the remaining 2 kg.',
                null,
                ['grn_number' => 'GRN-000001'],
            );
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }

        $this->command?->info('Controls (doc §13): 5 document sequences, 1 pending approval (APR-000001), and QA hold alert notification seeded.');
    }

    /**
     * Doc §6.1 unit roles per product, keyed by product code.
     *
     * @return array<string, array{purchase: string, stock: string, sales: string, production: string}>
     */
    private function roleDefinitions(): array
    {
        return [
            // Fabric is measured (bought, stocked, sold, produced) in metres.
            'POP1' => ['purchase' => 'M', 'stock' => 'M', 'sales' => 'M', 'production' => 'M'],
            'OXF1' => ['purchase' => 'M', 'stock' => 'M', 'sales' => 'M', 'production' => 'M'],
            // Yarn is bought/stocked/sold by weight but produced in cones —
            // exactly the "different unit per role" case from the documentation.
            'COM40' => ['purchase' => 'KG', 'stock' => 'KG', 'sales' => 'KG', 'production' => 'CONE'],
        ];
    }

    /**
     * Doc §6.2 product-specific conversions: 1 package of X = N stock units.
     *
     * @return array<string, array{product: string, from: string, to: string, factor: float, note: string}>
     */
    private function conversionDefinitions(): array
    {
        return [
            ['product' => 'POP1', 'from' => 'ROLL', 'to' => 'M', 'factor' => 45, 'note' => 'Standard roll of Cotton Poplin 40s is about 45 m'],
            ['product' => 'OXF1', 'from' => 'ROLL', 'to' => 'M', 'factor' => 30, 'note' => 'Standard roll of Oxford Shirting is about 30 m'],
            ['product' => 'COM40', 'from' => 'BALE', 'to' => 'KG', 'factor' => 25, 'note' => 'Standard bale of 40s combed yarn weighs 25 kg'],
        ];
    }

    /** @return array<string, Unit>|null null when the catalogue is not seeded yet */
    private function units(): ?array
    {
        $codes = ['M', 'KG', 'ROLL', 'BALE', 'CONE'];
        $units = Unit::query()->whereIn('code', $codes)->get()->keyBy('code');

        foreach ($codes as $code) {
            if (! $units->has($code)) {
                return null;
            }
        }

        return $units->all();
    }

    /** @param  array<string, Unit>  $units */
    private function seedUnitRoles(Company $company, array $units): void
    {
        $seeded = 0;

        foreach ($this->roleDefinitions() as $code => $roles) {
            $product = Product::query()
                ->where('company_id', $company->id)
                ->where('code', $code)
                ->first();

            if ($product === null) {
                continue;
            }

            ProductUnitSetting::updateOrCreate(
                ['company_id' => $company->id, 'product_id' => $product->id],
                [
                    'purchase_unit_id' => $units[$roles['purchase']]->id,
                    'stock_unit_id' => $units[$roles['stock']]->id,
                    'sales_unit_id' => $units[$roles['sales']]->id,
                    'production_unit_id' => $units[$roles['production']]->id,
                ],
            );

            $seeded++;
        }

        $this->command?->info("Unit roles (doc §6.1): {$seeded} product(s) — fabric in metres, yarn kg bought / cones produced.");
    }

    /** @param  array<string, Unit>  $units */
    private function seedProductConversions(Company $company, array $units): void
    {
        $seeded = 0;

        foreach ($this->conversionDefinitions() as $definition) {
            $product = Product::query()
                ->where('company_id', $company->id)
                ->where('code', $definition['product'])
                ->first();

            if ($product === null) {
                continue;
            }

            ProductUnitConversion::updateOrCreate(
                [
                    'company_id' => $company->id,
                    'product_id' => $product->id,
                    'from_unit_id' => $units[$definition['from']]->id,
                    'to_unit_id' => $units[$definition['to']]->id,
                ],
                [
                    'factor' => $definition['factor'],
                    'note' => $definition['note'],
                    'is_active' => true,
                ],
            );

            $seeded++;
        }

        $this->command?->info("Product conversions (doc §6.2): {$seeded} override row(s) — roll→m and bale→kg escape hatches.");
    }

    /**
     * The four package stories (doc §6.3/§6.4). Runs at most once.
     *
     * @param  array<string, Unit>  $units
     */
    private function seedPackageStories(Company $company, array $units): void
    {
        $existing = InventoryPackage::query()->count();

        if ($existing > 0) {
            $this->command?->info("Packages: {$existing} already present — package story left untouched (journal is append-only).");

            return;
        }

        $service = app(PackageService::class);
        $userId = User::query()->where('username', RootUserSeeder::USERNAME)->value('id');

        $poplin = $this->product($company, 'POP1');
        $oxford = $this->product($company, 'OXF1');
        $yarn = $this->product($company, 'COM40');

        if ($poplin === null || $oxford === null || $yarn === null) {
            $this->command?->warn('DemoDataSeeder: demo products missing — package story skipped. Run the full seed.');

            return;
        }

        // ---- Story A: one variable 45.5 m roll through its whole life ----
        // received → partially issued → a return → offcut cut off → sealed.
        $roll = $service->create([
            'company_id' => $company->id,
            'package_code' => 'R-0001',
            'package_type_id' => $units['ROLL']->id,
            'product_id' => $poplin->id,
            'stock_unit_id' => $units['M']->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 45.5,
            'note' => 'Received against GRN-204, shade lot 12',
        ], $userId, 'GRN-204', PackageMovement::TYPE_RECEIPT);

        $service->partialIssue($roll, 10.25, $userId, 'SO-114');   // 45.5 → 35.25 m
        $service->returnQuantity($roll, 2.5, $userId, 'SO-114-RET'); // → 37.75 m

        $offcut = $service->offcut($roll, 5, $userId, 'CUT-09');   // → roll 32.75 m, offcut 5 m
        $service->relabel($offcut, 'R-0002', $userId);
        $service->close($roll, $userId);

        // ---- Story B: split a roll into two parts, then merge them back ----
        $split = $service->create([
            'company_id' => $company->id,
            'package_code' => 'R-0003',
            'package_type_id' => $units['ROLL']->id,
            'product_id' => $poplin->id,
            'stock_unit_id' => $units['M']->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 45.5,
            'note' => 'Opened for sample cutting',
        ], $userId);

        $parts = $service->split($split, [
            ['package_code' => 'R-0004', 'quantity' => 20, 'note' => 'Part A for sample cutting'],
            ['package_code' => 'R-0005', 'quantity' => 25.5, 'note' => 'Part B back in stock'],
        ], $userId, 'CUT-10');

        $service->merge($parts[0], $parts[1], $userId); // R-0004 = 45.5 m, R-0005 closed at 0
        $service->close($split, $userId);                // parent exhausted and sealed

        // ---- Story C: a STANDARD yarn bale (25 kg declared, 5 kg issued) ----
        $bale = $service->create([
            'company_id' => $company->id,
            'package_code' => 'B-0001',
            'package_type_id' => $units['BALE']->id,
            'product_id' => $yarn->id,
            'stock_unit_id' => $units['KG']->id,
            'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
            'standard_quantity' => 25,
            'original_quantity' => 25,
            'note' => '40s combed ring spun yarn, bale 7 of lot COT-9',
        ], $userId, 'GRN-228', PackageMovement::TYPE_RECEIPT);

        $service->partialIssue($bale, 5, $userId, 'SO-207'); // → 20 kg

        // ---- Story D: an inbound roll rejected for damage ----
        $damaged = $service->create([
            'company_id' => $company->id,
            'package_code' => 'R-0006',
            'package_type_id' => $units['ROLL']->id,
            'product_id' => $oxford->id,
            'stock_unit_id' => $units['M']->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 12,
            'note' => 'Inbound lot GRN-231',
        ], $userId, 'GRN-231', PackageMovement::TYPE_RECEIPT);

        $service->reject($damaged, 'Water damage in transit', $userId);

        $this->reportPackages();
    }

    private function product(Company $company, string $code): ?Product
    {
        return Product::query()
            ->where('company_id', $company->id)
            ->where('code', $code)
            ->first();
    }

    /** One understandable summary line: counts + which operations are shown. */
    private function reportPackages(): void
    {
        $packages = InventoryPackage::query()->count();
        $movements = PackageMovement::query()->count();
        $types = PackageMovement::query()
            ->distinct()
            ->orderBy('movement_type')
            ->pluck('movement_type')
            ->map(fn (string $type) => str_replace('_', ' ', $type))
            ->implode(', ');

        $open = InventoryPackage::query()->where('status', InventoryPackage::STATUS_OPEN)->count();
        $closed = InventoryPackage::query()->where('status', InventoryPackage::STATUS_CLOSED)->count();
        $rejected = InventoryPackage::query()->where('status', InventoryPackage::STATUS_REJECTED)->count();

        $this->command?->info("Packages: {$packages} ({$open} open, {$closed} closed, {$rejected} rejected) with {$movements} journal rows.");
        $this->command?->info("Movement types shown: {$types}.");
    }

    /**
     * Phases 16-19: baseline Super-Admin control profile, studio widget,
     * printable document template, and trash retention policy (idempotent).
     */
    private function seedPlatformAndStudioDefaults(Company $company): void
    {
        $rootUserId = User::query()->where('username', 'root')->value('id');

        XBusinessProfile::query()->firstOrCreate(
            ['company_id' => $company->id],
            [
                'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => true,
                'updated_by' => $rootUserId,
            ],
        );

        XRetentionSetting::query()->firstOrCreate(
            ['company_id' => $company->id],
            [
                'trash_days' => XRetentionSetting::DEFAULT_TRASH_DAYS,
                'updated_by' => $rootUserId,
            ],
        );

        XDocumentTemplate::query()->firstOrCreate(
            ['company_id' => $company->id, 'doc_type' => 'all'],
            [
                'template_preset' => 'classic_a4',
                'paper_size' => 'A4',
                'accent_color' => '#4f46e5',
                'show_qr_barcode' => true,
                'show_signature_box' => true,
                'show_batch_lot' => true,
                'show_gst_header_fields' => false,
                'updated_by' => $rootUserId,
            ],
        );

        XDashboardWidget::query()->firstOrCreate(
            ['company_id' => $company->id, 'title' => 'Mill Quick Guide'],
            [
                'body' => 'Use sidebar search (/) or Ctrl+K to jump straight to GRN, Quality, Production, or Dispatches.',
                'tone' => 'info',
                'sort_order' => 10,
                'is_active' => true,
                'updated_by' => $rootUserId,
            ],
        );

        // Phase 26 — default login & session security policy.
        XLoginPolicy::query()->firstOrCreate(
            ['company_id' => $company->id],
            array_merge(XLoginPolicy::DEFAULTS, [
                'updated_by' => $rootUserId,
            ]),
        );

        // Phase 28 — subscription plan catalogue & active company plan.
        $allModulesOn = array_fill_keys(XSubscriptionPlan::MODULE_KEYS, true);
        $plans = [
            [
                'code' => 'STARTER',
                'name' => 'Starter Mill',
                'description' => 'Core inventory, purchase, and quality operations for a single mill.',
                'module_bundle' => array_merge($allModulesOn, ['production' => false, 'wip' => false]),
                'limits' => ['max_branches' => 2, 'max_godowns' => 3, 'max_products' => 100, 'max_users' => 10],
                'sort_order' => 10,
            ],
            [
                'code' => 'PRO_MILL',
                'name' => 'Pro Textile Mill',
                'description' => 'Full 13-module ERP including formulas, BOM, production, WIP routes, and reports.',
                'module_bundle' => $allModulesOn,
                'limits' => ['max_branches' => 10, 'max_godowns' => 20, 'max_products' => 2500, 'max_users' => 100],
                'sort_order' => 20,
            ],
            [
                'code' => 'ENTERPRISE',
                'name' => 'Enterprise Group',
                'description' => 'Unlimited multi-branch textile group plan.',
                'module_bundle' => $allModulesOn,
                'limits' => [],
                'sort_order' => 30,
            ],
        ];

        $proPlan = null;
        foreach ($plans as $planData) {
            $plan = XSubscriptionPlan::query()->firstOrCreate(
                ['code' => $planData['code']],
                array_merge($planData, ['is_active' => true]),
            );
            if ($plan->code === 'PRO_MILL') {
                $proPlan = $plan;
            }
        }

        if ($proPlan !== null) {
            XCompanyPlan::query()->firstOrCreate(
                ['company_id' => $company->id],
                [
                    'plan_id' => $proPlan->id,
                    'started_at' => now()->toDateString(),
                    'trial_ends_at' => null,
                    'notes' => 'Seeded default mill plan',
                    'updated_by' => $rootUserId,
                ],
            );
        }

        // Phase 29 & 32 — starter per-company UI theme & design style bundle.
        XUiTheme::query()->firstOrCreate(
            ['company_id' => $company->id],
            [
                'theme_preset' => 'default',
                'design_style' => 'default',
                'color_mode' => 'preset',
                'gradient_angle' => '135deg',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'sidebar_collapsed_default' => false,
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'updated_by' => $rootUserId,
            ],
        );
    }

    /**
     * Phase 22: Staff directory demo records (one linked manager + one non-login floor worker)
     * with sample monthly salary and expense rows (idempotent).
     */
    private function seedStaffDemo(Company $company): void
    {
        $rootUserId = User::query()->where('username', 'root')->value('id');
        $managerId = User::query()
            ->where('company_id', $company->id)
            ->where('username', 'manager')
            ->value('id');

        $supervisor = Staff::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'STF-0001'],
            [
                'user_id' => $managerId,
                'name' => 'Ramesh Kumar',
                'phone' => '+91 98422 11001',
                'designation' => 'Weaving & Store Supervisor',
                'join_date' => '2025-04-01',
                'default_basic' => 24000.00,
                'default_allowances' => 2500.00,
                'bank_account_hint' => 'HDFC •••• 1001',
                'is_active' => true,
            ],
        );

        Staff::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'STF-0002'],
            [
                'user_id' => null,
                'name' => 'Karthik S',
                'phone' => '+91 98422 11002',
                'designation' => 'Senior Loom Operator',
                'join_date' => '2025-06-15',
                'default_basic' => 18500.00,
                'default_allowances' => 1500.00,
                'bank_account_hint' => 'SBI •••• 2002',
                'is_active' => true,
            ],
        );

        StaffSalary::query()->firstOrCreate(
            ['staff_id' => $supervisor->id, 'period_ym' => now()->format('Y-m')],
            [
                'basic' => 24000.00,
                'allowances' => 2500.00,
                'deductions' => 500.00,
                'paid_on' => now()->toDateString(),
                'notes' => 'Monthly mill supervision payroll',
                'created_by' => $rootUserId,
            ],
        );

        if ($supervisor->expenses()->doesntExist()) {
            StaffExpense::query()->create([
                'staff_id' => $supervisor->id,
                'spent_on' => now()->toDateString(),
                'category' => 'travel',
                'amount' => 450.00,
                'note' => 'Yarn sample transport & dye-house visit',
                'created_by' => $rootUserId,
            ]);
        }
    }
}
