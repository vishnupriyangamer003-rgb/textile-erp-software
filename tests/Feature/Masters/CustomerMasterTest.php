<?php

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
}
