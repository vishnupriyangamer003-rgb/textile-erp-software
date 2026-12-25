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

namespace Tests\Feature\Ui;

use App\Models\GoodsReceipt;
use App\Models\Inspection;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HumanFirstUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_flow_screens_render_status_stepper_and_plain_english_next_action(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();

        $po = PurchaseOrder::query()->where('po_number', 'PO-000001')->firstOrFail();
        $grn = GoodsReceipt::query()->where('grn_number', 'GRN-000001')->firstOrFail();
        $inspection = Inspection::query()->where('inspection_number', 'INS-000001')->firstOrFail();
        $mo = ProductionOrder::query()->where('order_number', 'MO-000001')->firstOrFail();
        $so = SalesOrder::query()->where('so_number', 'SO-000001')->firstOrFail();

        $this->actingAs($manager)->get(route('purchase.orders.show', $po))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Approved for receiving');

        $this->actingAs($manager)->get(route('purchase.grns.show', $grn))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Posted to Stock');

        $this->actingAs($manager)->get(route('quality.inspections.show', $inspection))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Signed Off');

        $this->actingAs($manager)->get(route('production.orders.show', $mo))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('In Progress');

        $this->actingAs($manager)->get(route('sales.orders.show', $so))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Confirmed');
    }

    public function test_help_tip_component_renders_accessible_glossary_tooltip(): void
    {
        $view = $this->blade('<x-help-tip term="QA Hold" meaning="Stock held pending lab test." />');

        $view->assertSee('Explain QA Hold')
            ->assertSee('Stock held pending lab test.');
    }
}
