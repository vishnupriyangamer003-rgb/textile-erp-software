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

namespace Tests\Feature\SuperAdmin;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 18 — Bills & Receipts UI (PLAN §8 `Bills & Receipts UI (P18)`):
 * non-`super-admin` 403 on the template customizer, the 4 presets switch
 * cleanly per company, and the documents stay strictly quantity-only.
 */
class SuperAdminPrintTemplateTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    private User $adminB;

    private PurchaseOrder $purchaseOrder;

    private GoodsReceipt $goodsReceipt;

    private Dispatch $dispatch;

    private ProductionOrder $productionOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->companyB = Company::create(['name' => 'Beta Spinning', 'code' => 'BET']);

        $branchA = Branch::create(['company_id' => $this->companyA->id, 'name' => 'Main', 'code' => 'MAIN']);
        $supplier = Supplier::create(['company_id' => $this->companyA->id, 'code' => 'SUP-1', 'name' => 'Alpha Yarns']);
        $customer = Customer::create(['company_id' => $this->companyA->id, 'code' => 'CUS-1', 'name' => 'Alpha Knits']);
        $unit = Unit::where('code', 'KG')->firstOrFail();

        $productType = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);
        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $productType->id,
            'code' => 'POP1',
            'name' => 'Poplin',
        ]);

        $this->purchaseOrder = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'branch_id' => $branchA->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-10',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'ordered_quantity' => 25,
            'stock_quantity' => 25,
            'status' => PurchaseOrderItem::STATUS_OPEN,
        ]);

        $this->goodsReceipt = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'branch_id' => $branchA->id,
            'grn_number' => 'GRN-000001',
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'receipt_date' => '2026-12-10',
            'status' => GoodsReceipt::STATUS_DRAFT,
        ]);

        GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $this->goodsReceipt->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'stock_unit_id' => $unit->id,
            'received_quantity' => 10,
            'accepted_quantity' => 9,
            'rejected_quantity' => 1,
            'held_quantity' => 0,
            'accepted_stock_quantity' => 9,
            'quality_status' => GoodsReceiptItem::QUALITY_ACCEPTED,
        ]);

        $salesOrder = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000001',
            'customer_id' => $customer->id,
            'order_date' => '2026-12-10',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);

        $this->dispatch = Dispatch::create([
            'company_id' => $this->companyA->id,
            'branch_id' => $branchA->id,
            'dispatch_number' => 'DSP-000001',
            'sales_order_id' => $salesOrder->id,
            'customer_id' => $customer->id,
            'dispatch_date' => '2026-12-10',
            'status' => Dispatch::STATUS_DRAFT,
        ]);

        $this->productionOrder = ProductionOrder::create([
            'company_id' => $this->companyA->id,
            'order_number' => 'MO-000001',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $product->id,
            'stock_unit_id' => $unit->id,
            'planned_quantity' => 50,
        ]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->adminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->adminB->assignRole('admin');
    }

    public function test_templates_table_exists_and_non_super_admin_receives_403(): void
    {
        $this->assertTrue(Schema::hasTable('x_document_templates'));

        $this->actingAs($this->adminA)
            ->get(route('superadmin.templates.show', $this->companyA))
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->get(route('superadmin.templates.preview', $this->companyA).'?doc_type=grn_receipt')
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.templates.update', $this->companyA), [
                'doc_type' => 'grn_receipt',
                'template_preset' => 'thermal_80mm',
                'paper_size' => '80mm',
                'accent_color' => '#000000',
                'reason' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->assertSame(0, XDocumentTemplate::query()->count());

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.templates.show', $this->companyA))
            ->assertOk()
            ->assertSee('Printable Document Studio')
            ->assertSee('Classic A4 Challan')
            ->assertSee('Compact 80mm Thermal');
    }

    public function test_four_presets_switch_cleanly_per_company_with_audit_trail(): void
    {
        $presets = [
            'grn_receipt' => ['classic_a4', 'A4'],
            'dispatch_bill' => ['modern_minimal_saas', 'A5'],
            'purchase_slip' => ['thermal_80mm', '80mm'],
            'production_jobcard' => ['detailed_traceability', 'A4'],
        ];

        foreach ($presets as $docType => [$preset, $paper]) {
            $this->actingAs($this->superAdmin)
                ->put(route('superadmin.templates.update', $this->companyA), [
                    'doc_type' => $docType,
                    'template_preset' => $preset,
                    'paper_size' => $paper,
                    'accent_color' => '#ff6600',
                    'show_qr_barcode' => '1',
                    'show_signature_box' => '1',
                    'show_batch_lot' => '1',
                    'reason' => "Set {$docType} to {$preset}",
                ])
                ->assertRedirect();

            $row = XDocumentTemplate::query()
                ->where('company_id', $this->companyA->id)
                ->where('doc_type', $docType)
                ->firstOrFail();

            $this->assertSame($preset, $row->template_preset);
            $this->assertSame($paper, $row->paper_size);
        }

        // One row per (company, doc_type) — upsert never duplicates.
        $this->assertSame(4, XDocumentTemplate::query()->where('company_id', $this->companyA->id)->count());

        // Company B keeps built-in defaults — zero Company A template leak.
        $this->assertSame(0, XDocumentTemplate::query()->where('company_id', $this->companyB->id)->count());

        $this->actingAs($this->adminB)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('#ff6600');

        // Every switch is an immutable audit row.
        $this->assertSame(
            4,
            XControlAudit::query()
                ->where('company_id', $this->companyA->id)
                ->where('control_area', 'document_template')
                ->count()
        );

        // Preview reflects the saved Company A preset …
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.templates.preview', $this->companyA).'?doc_type=grn_receipt')
            ->assertOk()
            ->assertSee('preset-classic_a4', false);

        // … while Company B previews the built-in default (the body class,
        // not the shared stylesheet, which lists every preset selector).
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.templates.preview', $this->companyB).'?doc_type=grn_receipt')
            ->assertOk()
            ->assertSee('class="tpl-doc preset-classic_a4', false)
            ->assertDontSee('class="tpl-doc preset-thermal_80mm', false);
    }

    public function test_all_four_documents_print_with_the_selected_preset_and_stay_quantity_only(): void
    {
        // Switch everything to the thermal roll so the preset is obvious in HTML.
        foreach (['grn_receipt', 'dispatch_bill', 'purchase_slip', 'production_jobcard'] as $docType) {
            $this->actingAs($this->superAdmin)
                ->put(route('superadmin.templates.update', $this->companyA), [
                    'doc_type' => $docType,
                    'template_preset' => 'thermal_80mm',
                    'paper_size' => '80mm',
                    'accent_color' => '#111111',
                    'show_qr_barcode' => '1',
                    'show_signature_box' => '1',
                    'show_batch_lot' => '1',
                    'reason' => "Thermal rolls for {$docType}",
                ])
                ->assertRedirect();
        }

        $pages = [
            route('purchase.grns.print', $this->goodsReceipt),
            route('purchase.orders.print', $this->purchaseOrder),
            route('sales.dispatches.print', $this->dispatch),
            route('production.orders.slip', $this->productionOrder),
        ];

        foreach ($pages as $url) {
            $response = $this->actingAs($this->adminA)->get($url);

            $response->assertOk()
                ->assertSee('preset-thermal_80mm', false)
                ->assertSee('paper-80mm', false)
                ->assertSee('tpl-sheet', false);

            // Quantity-only invariant: never a price, amount, currency or tax figure.
            $html = $response->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(price|amount|subtotal|grand total|₹|\\$\\d)/i', $html, "Monetary content leaked into {$url}");
        }
    }

    public function test_preview_falls_back_to_a_sample_sheet_and_rejects_unknown_presets(): void
    {
        // Company B has no documents yet → sample sheet, still styled by preset.
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.templates.preview', $this->companyB).'?doc_type=dispatch_bill&template_preset=modern_minimal_saas')
            ->assertOk()
            ->assertSee('Sample sheet', false)
            ->assertSee('preset-modern_minimal_saas', false);

        // An unknown preset never reaches the stylesheet.
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.templates.preview', $this->companyB).'?doc_type=grn_receipt&template_preset=evil%22onerror')
            ->assertOk()
            ->assertSee('preset-classic_a4', false)
            ->assertDontSee('preset-evil', false);

        // Saving an unsupported doc type fails validation and writes nothing.
        $this->actingAs($this->superAdmin)
            ->from(route('superadmin.templates.show', $this->companyA))
            ->put(route('superadmin.templates.update', $this->companyA), [
                'doc_type' => 'invoice_with_prices',
                'template_preset' => 'classic_a4',
                'paper_size' => 'A4',
                'accent_color' => '#000000',
                'reason' => 'Should not be allowed',
            ])
            ->assertSessionHasErrors('doc_type');

        $this->assertSame(0, XDocumentTemplate::query()->count());
    }
}
