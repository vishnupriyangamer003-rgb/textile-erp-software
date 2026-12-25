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

namespace Tests\Feature\Authz;

use App\Models\ApprovalRequest;
use App\Models\Attachment;
use App\Models\BomHeader;
use App\Models\BomVersion;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\DocumentSequence;
use App\Models\ExportJob;
use App\Models\Formula;
use App\Models\FormulaType;
use App\Models\FormulaVersion;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderStage;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityStandard;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffSalary;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Authorisation matrix (PLAN §8 "Auth").
 *
 * The matrix is derived from the ROUTES themselves: every route in a
 * permission-gated module namespace declares its required permission, and this
 * test walks each one × every role, asserting
 *
 *   • guest                → redirect to /login
 *   • role WITHOUT ability → 403
 *   • role WITH ability    → not 403, not 5xx
 *
 * so a newly added route is automatically covered the moment it is registered
 * (no test to remember to write). Adding a module = adding a namespace entry
 * to NAMESPACE_PINS below.
 */
class AuthzMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** Module namespace => pinned route count. */
    private const NAMESPACE_PINS = [
        'organisation' => 25, // 4 entities × 6 + switch-company
        'masters' => 39,      // 6 entities × 6 + variants sync/store/update
        'units' => 8,         // catalogue: index + create/store + edit/update + delete + conversion store/delete
        'packages' => 13,     // index/create/store/show/slip/trace + issue/split/relabel/merge/close/reject/transfer
        'inventory' => 17,    // godowns (9) + stock/movements enquiry (2) + adjustments create/store (2) + reservations index/create/store/release (4)
        'purchase' => 19,     // orders (11+print) + grns (6+print)
        'quality' => 17,      // standards (6) + inspections (6) + holds (2) + attachments (3)
        'formulas' => 11,     // index/create/store/show/edit/update + new version/test/approve/retire/preview
        'bom' => 13,          // index/create/store/show/edit/update + new version/explode/approve/retire + attachments (3)
        'sales' => 25,        // orders (11) + allocations (3) + requirements (3) + dispatches (6+trace+print)
        'production' => 23,   // orders (8+slip+trace) + materials (4) + outputs (1) + stages (4) + attachments (3) + stages.complete (1)
        'wip' => 18,         // board (2) + routes (10) + movements (3) + rejections (2) + assignment (1)
        'approvals' => 4,    // index + approve + reject + cancel
        'audit' => 1,        // index
        'settings' => 4,     // roles + sequences.update + attachments.restore + attachments.destroy
        'reports' => 4,      // index + show + export + exports.download
        'staff' => 16,       // index/create/store/edit/update/destroy/show/role.update + salaries.(index/generate/store/update/mark-paid/destroy/payslip) + expenses.store
        'finance' => 12,     // invoices (7) + ledgers (2) + costing (2) + print (1)
    ];

    /** Module namespace => the exact permission set its routes may declare. */
    private const NAMESPACE_PERMISSIONS = [
        'organisation' => ['organisation.create', 'organisation.delete', 'organisation.update', 'organisation.view'],
        'masters' => ['masters.create', 'masters.delete', 'masters.update', 'masters.view'],
        'units' => ['units.create', 'units.delete', 'units.update', 'units.view'],
        // Packages are lifecycle operations on stock: no destructive delete
        // route — closure and rejection live under units.update.
        'packages' => ['units.create', 'units.update', 'units.view'],
        // Destructive deletes are `adjust` — inventory has no delete action
        // in RolePermissionSeeder, and removing an address IS an adjustment.
        'inventory' => ['inventory.adjust', 'inventory.create', 'inventory.update', 'inventory.view'],
        'purchase' => ['purchase.approve', 'purchase.create', 'purchase.delete', 'purchase.update', 'purchase.view'],
        // No delete: quality history is append-only. `approve` is the verdict
        // sign-off AND the gate on spending a hold (a release posts stock).
        'quality' => ['quality.approve', 'quality.create', 'quality.update', 'quality.view'],
        'formulas' => ['formulas.approve', 'formulas.create', 'formulas.update', 'formulas.view'],
        'bom' => ['bom.approve', 'bom.create', 'bom.update', 'bom.view'],
        // `approve` is the order confirmation (the commitment that makes lines
        // allocatable); `update` covers edits, allocation, release, production
        // requests and posting a dispatch; `delete` is drafts only.
        'sales' => ['sales.approve', 'sales.create', 'sales.delete', 'sales.update', 'sales.view'],
        'production' => ['production.create', 'production.delete', 'production.update', 'production.view'],
        'wip' => ['wip.create', 'wip.update', 'wip.view'],
        'approvals' => ['approvals.approve', 'approvals.view'],
        'audit' => ['audit.view'],
        'settings' => ['settings.update', 'settings.view'],
        'reports' => ['reports.export', 'reports.view'],
        'staff' => ['staff.create', 'staff.delete', 'staff.update', 'staff.view'],
        'finance' => ['finance.approve', 'finance.create', 'finance.delete', 'finance.update', 'finance.view'],
    ];

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Section $section;

    private Staff $staff;

    private StaffSalary $salary;

    private Invoice $invoice;

    private Supplier $supplier;

    private Customer $customer;

    private ProductType $productType;

    private Category $category;

    private Product $product;

    private ProductAttribute $attribute;

    private ProductVariant $variant;

    private Unit $unit;

    private UnitConversion $conversion;

    private InventoryPackage $package;

    private Godown $godown;

    private Location $location;

    private StockBalance $balance;

    private PurchaseOrder $purchaseOrder;

    private GoodsReceipt $goodsReceipt;

    private GoodsReceiptItem $goodsReceiptItem;

    private QualityStandard $standard;

    private Inspection $inspection;

    private Attachment $attachment;

    private Formula $formula;

    private FormulaVersion $formulaVersion;

    private BomHeader $bomHeader;

    private BomVersion $bomVersion;

    private Attachment $bomAttachment;

    private SalesOrder $salesOrder;

    private SalesOrderItem $salesOrderItem;

    private SalesAllocation $salesAllocation;

    private SalesProductionRequirement $salesRequirement;

    private Dispatch $dispatch;

    private DispatchItem $dispatchItem;

    private ProductionStage $productionStage;

    private ProductionOrder $productionOrder;

    private ProductionOrderStage $productionOrderStage;

    private Attachment $productionAttachment;

    private ProductionRoute $productionRoute;

    private ProductionRouteStage $productionRouteStage;

    private ProductionStageEntry $productionEntry;

    private ProductionStageRejection $productionRejection;

    private ApprovalRequest $approvalRequest;

    private DocumentSequence $documentSequence;

    private ExportJob $exportJob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Matrix Mills', 'code' => 'MTX']);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'name' => 'Main', 'code' => 'MAIN']);
        $this->department = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'Weaving',
            'code' => 'WEAV',
        ]);
        $this->section = Section::create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'name' => 'Warp',
            'code' => 'WARP',
        ]);

        $this->supplier = Supplier::create([
            'company_id' => $this->company->id,
            'code' => 'SUP-1',
            'name' => 'Matrix Yarns',
        ]);
        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'code' => 'CUS-1',
            'name' => 'Matrix Knits',
        ]);
        $this->staff = Staff::create([
            'company_id' => $this->company->id,
            'code' => 'STF-1',
            'name' => 'Matrix Weaver',
            'designation' => 'Weaver',
            'is_active' => true,
        ]);
        $this->salary = StaffSalary::create([
            'staff_id' => $this->staff->id,
            'period_ym' => '2026-12',
            'basic' => 20000,
        ]);
        $this->invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_type' => Invoice::TYPE_SALES,
            'invoice_number' => 'INV-000001',
            'invoice_date' => now()->toDateString(),
            'status' => Invoice::STATUS_DRAFT,
            'customer_id' => $this->customer->id,
            'tax_mode' => Invoice::TAX_CGST_SGST,
            'subtotal' => 1000,
            'tax_total' => 50,
            'grand_total' => 1050,
        ]);
        $this->productType = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);
        $this->category = Category::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->productType->id,
            'code' => 'COT',
            'name' => 'Cotton',
        ]);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->productType->id,
            'category_id' => $this->category->id,
            'code' => 'POP1',
            'name' => 'Poplin',
        ]);
        $this->attribute = ProductAttribute::create([
            'company_id' => $this->company->id,
            'code' => 'GSM',
            'name' => 'GSM',
            'data_type' => 'measurement',
        ]);
        $this->variant = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'sku' => 'POP1-STD',
            'name' => 'Poplin Standard',
            'combination' => ['manual' => ['code' => 'MANUAL', 'value' => 'Standard']],
            'combo_hash' => sha1('matrix-std'),
        ]);

        // Phase 3 — global catalogue + one package so the units/packages
        // route namespaces resolve their placeholders.
        $this->unit = Unit::where('code', 'KG')->firstOrFail();
        $this->conversion = UnitConversion::firstOrFail();
        $this->package = InventoryPackage::create([
            'company_id' => $this->company->id,
            'package_code' => 'PKG-000001',
            'package_type_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
            'product_id' => $this->product->id,
            'product_variant_id' => $this->variant->id,
            'stock_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'quantity_type' => 'actual',
            'original_quantity' => 45.5,
            'available_quantity' => 45.5,
            'status' => 'open',
        ]);

        // Phase 4 — a stock address so the inventory route namespace can
        // resolve its {godown} / {location} placeholders.
        $this->godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);
        $this->location = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->godown->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);
        // …and a balance row so inventory.reservations/{balance}/release
        // resolves its placeholder (the release route binds {balance}).
        $this->balance = StockBalance::create([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
            'quantity' => 45.5,
            'reserved' => 10,
        ]);

        // Phase 5 — draft PO and draft GRN (no destination override) so the
        // purchase route namespace resolves its {purchase_order} / {goods_receipt} placeholders.
        $this->purchaseOrder = PurchaseOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        PurchaseOrderItem::create([
            'company_id' => $this->company->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'ordered_quantity' => 25,
            'stock_quantity' => 25,
            'status' => PurchaseOrderItem::STATUS_OPEN,
        ]);

        $this->goodsReceipt = GoodsReceipt::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'grn_number' => 'GRN-000001',
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'status' => GoodsReceipt::STATUS_DRAFT,
        ]);

        $this->goodsReceiptItem = GoodsReceiptItem::create([
            'company_id' => $this->company->id,
            'goods_receipt_id' => $this->goodsReceipt->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'stock_unit_id' => $this->unit->id,
            'received_quantity' => 10,
            'accepted_quantity' => 10,
            'rejected_quantity' => 0,
            'held_quantity' => 0,
            'accepted_stock_quantity' => 10,
            'quality_status' => GoodsReceiptItem::QUALITY_ACCEPTED,
            'suggested_godown_id' => $this->godown->id,
            'suggestion_rule' => 'company_fallback',
        ]);

        GoodsReceiptAllocation::create([
            'company_id' => $this->company->id,
            'goods_receipt_item_id' => $this->goodsReceiptItem->id,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
            'quantity' => 10,
            'stock_quantity' => 10,
            'suggested_godown_id' => $this->godown->id,
            'is_override' => false,
        ]);

        // Phase 6 — a standard and a completed inspection so the quality route
        // namespace resolves its {standard} / {inspection} placeholders.
        $this->standard = QualityStandard::create([
            'company_id' => $this->company->id,
            'code' => 'QS-MATRIX',
            'name' => 'Matrix incoming check',
            'applies_to' => QualityStandard::APPLIES_ALL,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'is_active' => true,
        ]);

        $this->inspection = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000001',
            'quality_standard_id' => $this->standard->id,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'goods_receipt_id' => $this->goodsReceipt->id,
            'goods_receipt_item_id' => $this->goodsReceiptItem->id,
            'product_id' => $this->product->id,
            'lot_reference' => 'MATRIX-LOT-1',
            'inspected_quantity' => 10,
            'unit_id' => $this->unit->id,
            'status' => Inspection::STATUS_DRAFT,
            'result' => Inspection::RESULT_PENDING,
        ]);

        $this->attachment = Attachment::create([
            'company_id' => $this->company->id,
            'attachable_type' => 'inspection',
            'attachable_id' => $this->inspection->id,
            'disk' => 'local',
            'path' => 'attachments/matrix/sample.pdf',
            'original_name' => 'sample.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'category' => Attachment::CATEGORY_TEST_CERTIFICATE,
        ]);

        // Phase 7 — a formula draft (with one variable and a passing test case)
        // and a one-component BOM draft so the formulas/bom placeholders bind.
        $formulaType = FormulaType::create([
            'company_id' => $this->company->id,
            'code' => 'CONS',
            'name' => 'Consumption',
            'is_active' => true,
        ]);

        $this->formula = Formula::create([
            'company_id' => $this->company->id,
            'formula_type_id' => $formulaType->id,
            'code' => 'FRM-MATRIX',
            'name' => 'Matrix consumption',
            'is_active' => true,
        ]);

        $this->formulaVersion = FormulaVersion::create([
            'company_id' => $this->company->id,
            'formula_id' => $this->formula->id,
            'version_no' => 1,
            'status' => FormulaVersion::STATUS_DRAFT,
            'expression' => 'qty * 2',
            'output_unit_id' => $this->unit->id,
            'precision' => 6,
            'rounding_mode' => FormulaVersion::ROUNDING_HALF_UP,
        ]);

        $this->formulaVersion->variables()->create([
            'company_id' => $this->company->id,
            'code' => 'qty',
            'label' => 'Quantity',
            'data_type' => 'decimal',
            'is_required' => true,
        ]);

        $this->bomHeader = BomHeader::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'code' => 'BOM-MATRIX',
            'name' => 'Matrix BOM',
            'product_id' => $this->product->id,
            'is_active' => true,
        ]);

        $this->bomVersion = BomVersion::create([
            'company_id' => $this->company->id,
            'bom_header_id' => $this->bomHeader->id,
            'version_no' => 1,
            'status' => BomVersion::STATUS_DRAFT,
            'base_quantity' => 1,
            'yield_unit_id' => $this->unit->id,
        ]);

        $this->bomVersion->items()->create([
            'company_id' => $this->company->id,
            'sort_order' => 10,
            'component_product_id' => $this->product->id,
            'quantity_mode' => 'fixed',
            'fixed_quantity' => 1,
            'unit_id' => $this->unit->id,
            'wastage_pct' => 0,
        ]);

        $this->bomAttachment = Attachment::create([
            'company_id' => $this->company->id,
            'attachable_type' => 'bom_version',
            'attachable_id' => $this->bomVersion->id,
            'disk' => 'local',
            'path' => 'attachments/matrix/bom-spec.pdf',
            'original_name' => 'bom-spec.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'category' => Attachment::CATEGORY_SPEC_SHEET,
        ]);

        // Phase 8 — a draft sales order (line + allocation + production
        // requirement) and a draft dispatch so the sales placeholders bind.
        $this->salesOrder = SalesOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'so_number' => 'SO-MATRIX',
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-06',
            'status' => SalesOrder::STATUS_DRAFT,
        ]);

        $this->salesOrderItem = SalesOrderItem::create([
            'company_id' => $this->company->id,
            'sales_order_id' => $this->salesOrder->id,
            'line_no' => 1,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'stock_unit_id' => $this->unit->id,
            'ordered_quantity' => 10,
            'stock_quantity' => 10,
            'dispatched_stock_quantity' => 0,
            'status' => SalesOrderItem::STATUS_OPEN,
        ]);

        $this->salesAllocation = SalesAllocation::create([
            'company_id' => $this->company->id,
            'sales_order_id' => $this->salesOrder->id,
            'sales_order_item_id' => $this->salesOrderItem->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
            'allocated_stock_quantity' => 4,
            'dispatched_stock_quantity' => 0,
            'released_stock_quantity' => 0,
            'status' => SalesAllocation::STATUS_ACTIVE,
        ]);

        $this->salesRequirement = SalesProductionRequirement::create([
            'company_id' => $this->company->id,
            'sales_order_id' => $this->salesOrder->id,
            'sales_order_item_id' => $this->salesOrderItem->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'required_stock_quantity' => 6,
            'available_stock_snapshot' => 0,
            'allocated_stock_snapshot' => 4,
            'shortfall_quantity' => 6,
            'fulfilled_quantity' => 0,
            'status' => SalesProductionRequirement::STATUS_PENDING,
            'requested_at' => now(),
        ]);

        $this->dispatch = Dispatch::create([
            'company_id' => $this->company->id,
            'sales_order_id' => $this->salesOrder->id,
            'customer_id' => $this->customer->id,
            'dispatch_number' => 'DSP-MATRIX',
            'dispatch_date' => '2026-12-06',
            'status' => Dispatch::STATUS_DRAFT,
        ]);

        $this->dispatchItem = DispatchItem::create([
            'company_id' => $this->company->id,
            'dispatch_id' => $this->dispatch->id,
            'sales_order_item_id' => $this->salesOrderItem->id,
            'line_no' => 1,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'stock_unit_id' => $this->unit->id,
            'dispatched_quantity' => 1,
            'stock_quantity' => 1,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
        ]);

        // Phase 9 — production stage, draft order, snapshotted order stage,
        // and job-card attachment so the production.* routes bind real models.
        $this->productionStage = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'WEAV',
            'name' => 'Weaving',
            'sort_order' => 10,
            'department_id' => $this->department->id,
            'is_active' => true,
        ]);

        $this->productionOrder = ProductionOrder::create([
            'company_id' => $this->company->id,
            'order_number' => 'MO-MATRIX',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->product->id,
            'stock_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'planned_quantity' => 50,
            'department_id' => $this->department->id,
        ]);

        $this->productionOrderStage = ProductionOrderStage::create([
            'company_id' => $this->company->id,
            'production_order_id' => $this->productionOrder->id,
            'production_stage_id' => $this->productionStage->id,
            'name' => 'Weaving',
            'sort_order' => 10,
            'status' => ProductionOrderStage::STATUS_PENDING,
        ]);

        $this->productionAttachment = Attachment::create([
            'company_id' => $this->company->id,
            'attachable_type' => 'production_order',
            'attachable_id' => $this->productionOrder->id,
            'disk' => 'local',
            'path' => 'attachments/matrix/job-card.pdf',
            'original_name' => 'job-card.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'category' => Attachment::CATEGORY_SPEC_SHEET,
        ]);

        // Phase 10 — a configured route with one stage row, a ledger entry
        // and a recorded rejection so the wip.* placeholders bind real models.
        $this->productionRoute = ProductionRoute::create([
            'company_id' => $this->company->id,
            'code' => 'R-MATRIX',
            'name' => 'Matrix route',
            'applies_to' => ProductionRoute::APPLIES_ALL,
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->productionRouteStage = ProductionRouteStage::create([
            'company_id' => $this->company->id,
            'production_route_id' => $this->productionRoute->id,
            'production_stage_id' => $this->productionStage->id,
            'sort_order' => 10,
        ]);

        $this->productionEntry = ProductionStageEntry::create([
            'company_id' => $this->company->id,
            'production_order_id' => $this->productionOrder->id,
            'production_order_stage_id' => $this->productionOrderStage->id,
            'production_stage_id' => $this->productionStage->id,
            'type' => 'reject',
            'bucket' => 'rejected',
            'quantity' => 10,
            'unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'reason' => 'Holes in the cloth',
            'recorded_at' => now(),
        ]);

        $this->productionRejection = ProductionStageRejection::create([
            'company_id' => $this->company->id,
            'production_order_id' => $this->productionOrder->id,
            'production_stage_id' => $this->productionStage->id,
            'entry_id' => $this->productionEntry->id,
            'disposition' => ProductionStageRejection::DISPOSITION_REJECT,
            'quantity' => 10,
            'unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'reason' => 'Holes in the cloth',
            'decided_at' => now(),
        ]);

        // Phase 11 — controls & reports fixtures
        $requester = User::factory()->create(['company_id' => $this->company->id]);
        $this->approvalRequest = ApprovalRequest::create([
            'company_id' => $this->company->id,
            'request_number' => 'APR-000001',
            'module' => 'purchase',
            'approvable_type' => 'purchase_order',
            'approvable_id' => $this->purchaseOrder->id,
            'title' => 'Approve PO-000001',
            'status' => ApprovalRequest::STATUS_PENDING,
            'requested_by' => $requester->id,
            'requested_at' => now(),
        ]);

        $this->documentSequence = DocumentSequence::create([
            'company_id' => $this->company->id,
            'document_type' => 'purchase_order',
            'prefix' => 'PO-',
            'next_number' => 2,
            'padding' => 6,
            'is_active' => true,
        ]);

        $this->exportJob = ExportJob::create([
            'company_id' => $this->company->id,
            'user_id' => $requester->id,
            'report_key' => 'stock_balance',
            'format' => 'csv',
            'idempotency_key' => sha1('matrix-export'),
            'status' => ExportJob::STATUS_QUEUED,
            'disk' => 'local',
        ]);
    }

    /** @return Collection<int, RoutingRoute> */
    private function matrixRoutes(string $namespace): Collection
    {
        return collect(Route::getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with((string) $route->getName(), $namespace.'.'));
    }

    /** The permission a route demands, or null when it declares none. */
    private function permissionFor(RoutingRoute $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                return substr($middleware, strlen('permission:'));
            }
        }

        return null;
    }

    /** Substitute real records for {company} / {branch} / {supplier} / … placeholders. */
    private function uriFor(RoutingRoute $route): string
    {
        $map = [
            'company' => $this->company->id,
            'branch' => $this->branch->id,
            'department' => $this->department->id,
            'section' => $this->section->id,
            'supplier' => $this->supplier->id,
            'staff' => $this->staff->id,
            'salary' => $this->salary->id,
            'invoice' => $this->invoice->id,
            'customer' => $this->customer->id,
            'product_type' => $this->productType->id,
            'category' => $this->category->id,
            'product' => $this->product->id,
            'attribute' => $this->attribute->id,
            'variant' => $this->variant->id,
            'unit' => $this->unit->id,
            'conversion' => $this->conversion->id,
            'package' => $this->package->id,
            'godown' => $this->godown->id,
            'location' => $this->location->id,
            'balance' => $this->balance->id,
            'purchase_order' => $this->purchaseOrder->id,
            'goods_receipt' => $this->goodsReceipt->id,
            'standard' => $this->standard->id,
            'inspection' => $this->inspection->id,
            'attachment' => $this->attachment->id,
            'goods_receipt_item' => $this->goodsReceiptItem->id,
            'formula' => $this->formula->id,
            'bom' => $this->bomHeader->id,
            'sales_order' => $this->salesOrder->id,
            'sales_order_item' => $this->salesOrderItem->id,
            'allocation' => $this->salesAllocation->id,
            'requirement' => $this->salesRequirement->id,
            'dispatch' => $this->dispatch->id,
            'production_order' => $this->productionOrder->id,
            'production_order_stage' => $this->productionOrderStage->id,
            'production_stage' => $this->productionStage->id,
            'production_route' => $this->productionRoute->id,
            'production_route_stage' => $this->productionRouteStage->id,
            'production_stage_rejection' => $this->productionRejection->id,
            'approval' => $this->approvalRequest->id,
            'sequence' => $this->documentSequence->id,
            'attachmentId' => $this->attachment->id,
            'reportKey' => 'stock_balance',
            'export_job' => $this->exportJob->id,
        ];

        $name = (string) $route->getName();

        if (str_starts_with($name, 'formulas.')) {
            $map['version'] = $this->formulaVersion->id;
        }

        if (str_starts_with($name, 'bom.')) {
            $map['version'] = $this->bomVersion->id;
            $map['attachment'] = $this->bomAttachment->id;
        }

        if (str_starts_with($name, 'production.')) {
            $map['attachment'] = $this->productionAttachment->id;
        }

        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($map[$m[1]] ?? $m[1]), $route->uri());
    }

    private function methodFor(RoutingRoute $route): string
    {
        $methods = array_diff($route->methods(), ['HEAD', 'OPTIONS']);

        return array_values($methods)[0] ?? 'GET';
    }

    private function callRoute(User $user, RoutingRoute $route): TestResponse
    {
        $uri = '/'.$this->uriFor($route);

        return match ($this->methodFor($route)) {
            'POST' => $this->actingAs($user)->post($uri),
            'PUT' => $this->actingAs($user)->put($uri),
            'PATCH' => $this->actingAs($user)->patch($uri),
            'DELETE' => $this->actingAs($user)->delete($uri),
            default => $this->actingAs($user)->get($uri),
        };
    }

    /** One reusable user per role (roles are static, creating them per route would just slow the matrix down). */
    private function usersByRole(): array
    {
        $users = [];

        foreach (RolePermissionSeeder::ROLES as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $users[$role] = $user;
        }

        return $users;
    }

    /** Role => does it hold this ability? (super-admin bypasses via Gate::before) */
    private function roleAllows(string $permission, string $role): bool
    {
        return $role === 'super-admin'
            || in_array($permission, RolePermissionSeeder::permissionsForRole($role), true);
    }

    // ------------------------------------------------------------- coverage

    public function test_every_permission_gated_route_declares_a_permission(): void
    {
        foreach (array_keys(self::NAMESPACE_PINS) as $namespace) {
            $routes = $this->matrixRoutes($namespace);

            $this->assertNotEmpty($routes, "no [{$namespace}] routes found — matrix is broken");

            foreach ($routes as $route) {
                $this->assertNotNull(
                    $this->permissionFor($route),
                    "route [{$route->getName()}] must declare a permission middleware",
                );
            }
        }
    }

    public function test_matrix_exercises_a_meaningful_number_of_routes_and_actions(): void
    {
        foreach (self::NAMESPACE_PINS as $namespace => $pinnedCount) {
            $routes = $this->matrixRoutes($namespace);

            $this->assertSame(
                $pinnedCount,
                $routes->count(),
                "[{$namespace}] route set changed — update NAMESPACE_PINS",
            );

            $permissions = $routes->map(fn (RoutingRoute $route) => $this->permissionFor($route))->unique()->sort()->values();

            $this->assertSame(
                self::NAMESPACE_PERMISSIONS[$namespace],
                $permissions->all(),
                "[{$namespace}] permission set changed — update NAMESPACE_PERMISSIONS",
            );
        }
    }

    // ---------------------------------------------------------------- guest

    public function test_guest_is_redirected_to_login_from_every_route(): void
    {
        foreach (array_keys(self::NAMESPACE_PINS) as $namespace) {
            foreach ($this->matrixRoutes($namespace) as $route) {
                $uri = '/'.$this->uriFor($route);

                $response = match ($this->methodFor($route)) {
                    'GET' => $this->get($uri),
                    'POST' => $this->post($uri),
                    'PUT' => $this->put($uri),
                    'PATCH' => $this->patch($uri),
                    'DELETE' => $this->delete($uri),
                };

                $this->assertSame(
                    302,
                    $response->getStatusCode(),
                    "guest was not redirected on [{$route->getName()}] {$uri}",
                );
                $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
            }
        }
    }

    // ----------------------------------------------------------- deny matrix

    public function test_every_role_without_the_ability_is_rejected_with_403(): void
    {
        $users = $this->usersByRole();
        $checks = 0;

        foreach (array_keys(self::NAMESPACE_PINS) as $namespace) {
            foreach ($this->matrixRoutes($namespace) as $route) {
                $permission = $this->permissionFor($route);

                foreach (RolePermissionSeeder::ROLES as $role) {
                    if ($this->roleAllows($permission, $role)) {
                        continue;
                    }

                    $response = $this->callRoute($users[$role], $route);

                    $this->assertSame(
                        403,
                        $response->getStatusCode(),
                        "role [{$role}] must get 403 on [{$route->getName()}] ({$permission}), got {$response->getStatusCode()}",
                    );

                    $checks++;
                }
            }
        }

        $this->assertGreaterThan(20, $checks, 'deny matrix ran too few checks — role/permission mapping looks broken');
    }

    // ---------------------------------------------------------- allow matrix

    public function test_every_role_with_the_ability_is_not_rejected(): void
    {
        $users = $this->usersByRole();
        $checks = 0;

        foreach (array_keys(self::NAMESPACE_PINS) as $namespace) {
            foreach ($this->matrixRoutes($namespace) as $route) {
                $permission = $this->permissionFor($route);

                foreach (RolePermissionSeeder::ROLES as $role) {
                    if (! $this->roleAllows($permission, $role)) {
                        continue;
                    }

                    $status = $this->callRoute($users[$role], $route)->getStatusCode();

                    $this->assertNotSame(
                        403,
                        $status,
                        "role [{$role}] holds [{$permission}] but was rejected on [{$route->getName()}]",
                    );

                    $this->assertLessThan(
                        500,
                        $status,
                        "role [{$role}] holding [{$permission}] caused a server error on [{$route->getName()}]",
                    );

                    $checks++;
                }
            }
        }

        $this->assertGreaterThan(50, $checks, 'allow matrix ran too few checks — role/permission mapping looks broken');
    }

    // ------------------------------------------------- session / csrf / theme

    public function test_authenticated_user_without_any_role_can_reach_unrestricted_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/profile')->assertOk();
    }

    public function test_forms_emit_a_csrf_token_and_session_cookie(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->get('/organisation/companies/create');

        $response->assertOk();
        $response->assertSee('name="_token"', false);
        $response->assertCookie(config('session.cookie'));
    }

    public function test_theme_selection_is_bootstrapped_before_first_paint(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard');

        $response->assertOk();
        // Inline pre-paint script prevents the light/dark flash (PLAN §1 UI direction).
        $response->assertSee("localStorage.getItem('erp-theme')", false);
        $response->assertSee('aria-label="Toggle colour theme"', false);
    }

    public function test_denied_response_is_403_not_a_redirect_or_500(): void
    {
        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $response = $this->actingAs($viewer)->post('/organisation/companies', ['name' => 'X', 'code' => 'XXX']);

        $response->assertForbidden();
        $this->assertSame(0, Company::where('code', 'XXX')->count(), 'denied request must not mutate data');
    }
}
