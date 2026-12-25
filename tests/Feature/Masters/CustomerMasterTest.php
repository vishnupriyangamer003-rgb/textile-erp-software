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

use App\Models\Customer;
use App\Models\SalesOrder;
use Tests\Feature\Masters\Concerns\PartyMasterCases;
use Tests\TestCase;

/**
 * Customer master — PLAN Phase 2 task 2.5.
 * Same fifteen cases as suppliers via PartyMasterCases, minus the payment-terms
 * field (finance is out of scope, PLAN §0) — asserted by test_edit_form_is_prefilled.
 */
class CustomerMasterTest extends TestCase
{
    use PartyMasterCases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPartyMasters();
    }

    protected function partyModel(): string
    {
        return Customer::class;
    }

    protected function routeBase(): string
    {
        return 'masters.customers';
    }

    protected function morphAlias(): string
    {
        return 'customer';
    }

    protected function orderModel(): string
    {
        return SalesOrder::class;
    }

    protected function hasPaymentTerms(): bool
    {
        return false;
    }

    /**
     * Override PartyMasterCases: SalesOrder now exists, so Customer::hasChildren()
     * actively blocks deletion when orders exist while still letting an
     * unreferenced customer soft-delete cleanly.
     */
    public function test_delete_guard_is_inert_until_orders_exist(): void
    {
        $admin = $this->adminOf($this->companyA);

        $freeCustomer = $this->makeParty($this->companyA, 'CUS-FREE', 'Free Knits');
        $this->assertTrue(class_exists($this->orderModel()));
        $this->assertFalse($freeCustomer->hasChildren());

        $this->actingAs($admin)
            ->delete($this->url("/{$freeCustomer->id}"))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($this->table(), ['id' => $freeCustomer->id]);

        $orderCustomer = $this->makeParty($this->companyA, 'CUS-ORD', 'Ordered Knits');
        SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000001',
            'customer_id' => $orderCustomer->id,
            'order_date' => '2026-12-08',
            'status' => SalesOrder::STATUS_DRAFT,
        ]);

        $this->assertTrue($orderCustomer->hasChildren());
        $this->actingAs($admin)
            ->delete($this->url("/{$orderCustomer->id}"))
            ->assertSessionHas('error');
        $this->assertNull($orderCustomer->fresh()->deleted_at);
    }
}
