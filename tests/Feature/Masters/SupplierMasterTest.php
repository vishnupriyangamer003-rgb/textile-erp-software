<?php

namespace Tests\Feature\Masters;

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
}
