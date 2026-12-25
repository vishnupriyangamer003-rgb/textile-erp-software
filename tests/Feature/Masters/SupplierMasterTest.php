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

namespace Tests\Feature\Masters;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Tests\Feature\Masters\Concerns\PartyMasterCases;
use Tests\TestCase;

/**
 * Supplier master — PLAN Phase 2 task 2.5.
 * The fifteen cases live in PartyMasterCases; this class supplies the supplier
 * specifics (model, routes, audit alias, the delete-guard order model).
 */
class SupplierMasterTest extends TestCase
{
    use PartyMasterCases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPartyMasters();
    }

    protected function partyModel(): string
    {
        return Supplier::class;
    }

    protected function routeBase(): string
    {
        return 'masters.suppliers';
    }

    protected function morphAlias(): string
    {
        return 'supplier';
    }

    protected function orderModel(): string
    {
        return PurchaseOrder::class;
    }

    protected function hasPaymentTerms(): bool
    {
        return true;
    }

    /**
     * Override PartyMasterCases: PurchaseOrder and GoodsReceipt now exist,
     * so Supplier::hasChildren() actively blocks deletion when either exists
     * while still letting an unreferenced supplier soft-delete cleanly.
     */
    public function test_delete_guard_is_inert_until_orders_exist(): void
    {
        $admin = $this->adminOf($this->companyA);

        $freeSupplier = $this->makeParty($this->companyA, 'SUP-FREE', 'Free Yarns');
        $this->assertTrue(class_exists($this->orderModel()));
        $this->assertFalse($freeSupplier->hasChildren());

        $this->actingAs($admin)
            ->delete($this->url("/{$freeSupplier->id}"))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($this->table(), ['id' => $freeSupplier->id]);

        $poSupplier = $this->makeParty($this->companyA, 'SUP-PO', 'PO Yarns');
        PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $poSupplier->id,
            'order_date' => '2026-12-06',
        ]);

        $this->assertTrue($poSupplier->hasChildren());
        $this->actingAs($admin)
            ->delete($this->url("/{$poSupplier->id}"))
            ->assertSessionHas('error');
        $this->assertNull($poSupplier->fresh()->deleted_at);

        $grnSupplier = $this->makeParty($this->companyA, 'SUP-GRN', 'Standalone GRN Yarns');
        GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'grn_number' => 'GRN-000001',
            'purchase_order_id' => null,
            'supplier_id' => $grnSupplier->id,
            'receipt_date' => '2026-12-06',
        ]);

        $this->assertTrue($grnSupplier->hasChildren());
        $this->actingAs($admin)
            ->delete($this->url("/{$grnSupplier->id}"))
            ->assertSessionHas('error');
        $this->assertNull($grnSupplier->fresh()->deleted_at);
    }
}
