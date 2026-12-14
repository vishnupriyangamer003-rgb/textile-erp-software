<?php

namespace Tests\Feature\Ui;

use App\Models\BomHeader;
use App\Models\Company;
use App\Models\Dispatch;
use App\Models\Formula;
use App\Models\GoodsReceipt;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\PurchaseOrder;
use App\Models\QualityStandard;
use App\Models\SalesOrder;
use App\Models\Staff;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 33 — User-Friendliness Audit & Close-Out (agent/phase-33-spec.md).
 *
 * These tests pin friendliness on the RENDERED page (not on standalone
 * components), which is how defect D1 slipped through HumanFirstUiTest.
 */
class UserFriendlinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_help_tip_inside_the_next_action_box_renders_on_the_real_screen(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();
        $po = PurchaseOrder::query()->where('po_number', 'PO-000001')->firstOrFail();

        // D1 regression: next-action.blade.php never rendered its default slot,
        // so the app's only glossary tip was silently dropped from this page.
        $this->actingAs($manager)->get(route('purchase.orders.show', $po))
            ->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Explain Short-Close')
            ->assertSee('Closes remaining pending quantities');
    }

    /**
     * 33.2 — every detail screen explains what happens next (G1).
     *
     * Screens with a real status flow also carry the numbered stepper; screens
     * whose subject has no lifecycle (a report, a trace, a reference table)
     * deliberately show the guidance box only.
     */
    public function test_every_detail_screen_explains_what_happens_next(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();
        $this->actingAs($manager);

        $screens = $this->detailScreens();

        foreach ($screens as [$label, $url, $step]) {
            $response = $this->get($url)->assertOk();

            $response->assertSee('What happens next');

            if ($step !== null) {
                $response->assertSee('<span>'.$step.'</span>', false);
            }
        }

        $this->assertCount(16, $screens);
    }

    /**
     * 33.3 — the textile glossary reaches the pages where the terms first appear.
     *
     * Every tip resolves its wording from config/textile-terms.php, so the test
     * asserts the shared meaning text, not a copy of it.
     */
    public function test_textile_glossary_tips_render_on_the_real_screens(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();
        $this->actingAs($manager);

        $onHand = (string) config('textile-terms.on-hand');
        $qaHold = (string) config('textile-terms.qa-hold');
        $wastage = (string) config('textile-terms.wastage');
        $grn = (string) config('textile-terms.grn');
        $trace = (string) config('textile-terms.traceability');

        $this->get(route('inventory.stock.index'))
            ->assertOk()
            ->assertSee('Explain On hand')
            ->assertSee(e($onHand));

        $this->get(route('quality.holds.index'))
            ->assertOk()
            ->assertSee('Explain QA hold')
            ->assertSee(e($qaHold));

        $this->get(route('purchase.grns.index'))
            ->assertOk()
            ->assertSee('Explain GRN')
            ->assertSee(e($grn));

        $productionOrder = ProductionOrder::query()->where('order_number', 'MO-000001')->firstOrFail();
        $this->get(route('production.orders.show', $productionOrder))
            ->assertOk()
            ->assertSee('Explain Wastage')
            ->assertSee(e($wastage));

        $this->get(route('packages.trace', InventoryPackage::query()->firstOrFail()))
            ->assertOk()
            ->assertSee('Explain Traceability')
            ->assertSee(e($trace));
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string|null}>
     */
    private function detailScreens(): array
    {
        $company = Company::query()->firstOrFail();

        $dispatch = Dispatch::query()->first();
        if (! $dispatch) {
            $so = SalesOrder::query()->where('so_number', 'SO-000001')->firstOrFail();
            $dispatch = Dispatch::create([
                'company_id' => $so->company_id,
                'sales_order_id' => $so->id,
                'customer_id' => $so->customer_id,
                'dispatch_number' => 'DSP-UF-1',
                'dispatch_date' => now()->toDateString(),
                'status' => Dispatch::STATUS_DRAFT,
            ]);
        }

        return [
            ['purchase order', route('purchase.orders.show', PurchaseOrder::query()->where('po_number', 'PO-000001')->firstOrFail()), 'Draft'],
            ['goods receipt', route('purchase.grns.show', GoodsReceipt::query()->where('grn_number', 'GRN-000001')->firstOrFail()), 'Draft GRN'],
            ['inspection', route('quality.inspections.show', Inspection::query()->where('inspection_number', 'INS-000001')->firstOrFail()), 'Draft Readings'],
            ['production order', route('production.orders.show', ProductionOrder::query()->where('order_number', 'MO-000001')->firstOrFail()), 'Draft'],
            ['sales order', route('sales.orders.show', SalesOrder::query()->where('so_number', 'SO-000001')->firstOrFail()), 'Draft'],
            ['bom', route('bom.show', BomHeader::query()->firstOrFail()), 'Draft'],
            ['formula', route('formulas.show', Formula::query()->firstOrFail()), 'Draft'],
            ['package', route('packages.show', InventoryPackage::query()->firstOrFail()), 'Open'],
            ['quality standard', route('quality.standards.show', QualityStandard::query()->firstOrFail()), null],
            ['report', route('reports.show', 'stock_balance'), null],
            ['dispatch', route('sales.dispatches.show', $dispatch), 'Draft'],
            ['staff', route('staff.show', Staff::query()->firstOrFail()), null],
            ['company control plane', route('superadmin.show', $company), null],
            ['trace', route('packages.trace', InventoryPackage::query()->firstOrFail()), null],
            ['wip order', route('wip.orders.show', ProductionOrder::query()->where('order_number', 'MO-000001')->firstOrFail()), 'Draft'],
            ['wip route', route('wip.routes.show', ProductionRoute::query()->firstOrFail()), null],
        ];
    }
}
