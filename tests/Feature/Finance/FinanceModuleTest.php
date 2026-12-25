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

namespace Tests\Feature\Finance;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceModuleTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->companyA = Company::create(['code' => 'FINA', 'name' => 'Alpha Textiles', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'FINB', 'name' => 'Beta Spinning', 'is_active' => true]);

        $this->admin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->admin->assignRole('admin');
    }

    public function test_gst_invoice_lifecycle_payment_settlement_and_cross_company_isolation(): void
    {
        $customer = Customer::create(['company_id' => $this->companyA->id, 'code' => 'CUST1', 'name' => 'Anand Knits']);
        $foreignCustomer = Customer::create(['company_id' => $this->companyB->id, 'code' => 'CUST2', 'name' => 'Other Buyer']);

        $this->actingAs($this->admin)
            ->post(route('finance.invoices.store'), [
                'invoice_type' => 'sales',
                'invoice_date' => '2026-12-20',
                'tax_mode' => 'cgst_sgst',
                'customer_id' => $customer->id,
                'items' => [
                    [
                        'description' => 'Cotton Poplin 40s',
                        'hsn_sac' => '5208',
                        'quantity' => 100,
                        'rate' => 120,
                        'tax_rate' => 5,
                    ],
                ],
            ])
            ->assertRedirect();

        $invoice = Invoice::where('company_id', $this->companyA->id)->firstOrFail();
        $this->assertSame('12000.00', $invoice->subtotal);
        $this->assertSame('600.00', $invoice->tax_total);
        $this->assertSame('12600.00', $invoice->grand_total);

        // Issue invoice.
        $this->actingAs($this->admin)
            ->post(route('finance.invoices.issue', $invoice))
            ->assertRedirect();
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);

        // Printable GST invoice renders.
        $this->actingAs($this->admin)
            ->get(route('finance.invoices.print', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Cotton Poplin 40s');

        // Record full receipt and verify automatic PAID transition.
        $this->actingAs($this->admin)
            ->post(route('finance.ledgers.payments.store'), [
                'payment_type' => 'receipt',
                'payment_date' => '2026-12-21',
                'invoice_id' => $invoice->id,
                'amount' => 12600,
                'mode' => 'neft',
                'reference' => 'UTR12345',
            ])
            ->assertRedirect(route('finance.ledgers.index'));

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(0.0, $invoice->fresh()->balanceDue());

        // Cross-company isolation.
        $foreignInvoice = Invoice::create([
            'company_id' => $this->companyB->id,
            'invoice_type' => 'sales',
            'invoice_number' => 'INV-999999',
            'invoice_date' => '2026-12-20',
            'customer_id' => $foreignCustomer->id,
            'tax_mode' => 'igst',
            'subtotal' => 500,
            'tax_total' => 25,
            'grand_total' => 525,
        ]);
        $this->actingAs($this->admin)->get(route('finance.invoices.show', $foreignInvoice))->assertForbidden();
        $this->actingAs($this->admin)->get(route('finance.invoices.print', $foreignInvoice))->assertForbidden();
    }

    public function test_production_batch_costing_computes_total_and_unit_cost(): void
    {
        $unit = Unit::firstOrFail();
        $type = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'code' => 'POP-1',
            'name' => 'Poplin Grey',
            'stock_unit_id' => $unit->id,
        ]);
        $order = ProductionOrder::create([
            'company_id' => $this->companyA->id,
            'order_number' => 'MO-COST-1',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_IN_PROGRESS,
            'product_id' => $product->id,
            'stock_unit_id' => $unit->id,
            'planned_quantity' => 100,
            'received_good_quantity' => 100,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->post(route('finance.costing.store', $order), [
                'material_cost' => 8000,
                'labor_cost' => 1500,
                'dyeing_overhead_cost' => 1000,
                'other_cost' => 0,
                'scrap_recovery' => 500,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('production_cost_sheets', [
            'production_order_id' => $order->id,
            'total_cost' => '10000.00',
            'unit_cost' => '100.0000',
        ]);
    }
}
