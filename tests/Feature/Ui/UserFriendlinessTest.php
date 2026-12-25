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
     * 33.4 — every control on every detail screen has an accessible name.
     *
     * A placeholder is not a label (it disappears on the first keystroke), so
     * each input/select/textarea must carry aria-label, aria-labelledby or an
     * associated <label>. The skip link is checked on the same pass.
     */
    public function test_every_control_on_every_detail_screen_has_an_accessible_name(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();
        $this->actingAs($manager);

        foreach ($this->detailScreens() as [$label, $url, $step]) {
            $response = $this->get($url)->assertOk();
            $html = (string) $response->getContent();

            $response->assertSee('Skip to main content');
            $this->assertStringContainsString('id="erp-main-content"', $html, "Skip link target missing on {$label}");

            $doc = $this->parseHtml($html);
            $labelled = 0;

            foreach ($doc->getElementsByTagName('*') as $control) {
                if (! in_array(strtolower($control->tagName), ['input', 'select', 'textarea'], true)) {
                    continue;
                }

                if (strtolower((string) $control->getAttribute('type')) === 'hidden') {
                    continue;
                }

                $this->assertTrue($this->controlHasAccessibleName($control), "Unlabelled control on {$label}: <".$control->tagName.' '.$control->getAttribute('name').'>');

                $labelled++;
            }

            $this->assertGreaterThan(0, $labelled, "No controls found on {$label} — the DOM parse may have failed");
        }
    }

    private function controlHasAccessibleName(\DOMElement $control): bool
    {
        if (trim((string) $control->getAttribute('aria-label')) !== '') {
            return true;
        }

        $by = trim((string) $control->getAttribute('aria-labelledby'));
        if ($by !== '') {
            $xpath = new \DOMXPath($control->ownerDocument);
            $target = $xpath->query('//*[@id="'.explode(' ', $by)[0].'"]')->item(0);
            if ($target instanceof \DOMElement && trim($target->textContent) !== '') {
                return true;
            }
        }

        $id = $control->getAttribute('id');
        if ($id !== '') {
            $xpath = new \DOMXPath($control->ownerDocument);
            if ($xpath->query('//label[@for="'.str_replace('"', '', $id).'"]')->length > 0) {
                return true;
            }
        }

        for ($node = $control->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (strtolower($node->tagName) !== 'label') {
                continue;
            }

            if (trim($node->textContent) !== '') {
                return true;
            }

            // Alpine may fill the label copy from x-text at runtime, which is
            // invisible to a static parse but visible to a screen reader.
            $xpath = new \DOMXPath($control->ownerDocument);
            if ($xpath->query('.//*[@x-text or @x-html or @aria-label]', $node)->length > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * 33.5 — mill-facing copy stays plain (D3 / G5).
     *
     * Engineering wording is fine inside Blade comments (they never reach the
     * browser); this asserts the rendered HTML of every list and detail screen
     * is free of it.
     */
    public function test_mill_facing_copy_avoids_engineering_jargon(): void
    {
        $this->seed(DatabaseSeeder::class);

        $manager = User::query()->where('username', 'root')->firstOrFail();
        $this->actingAs($manager);

        $banned = [
            'x_control_audits',
            'audit_logs',
            'doc §',
            'append-only',
            'immutable record',
            'idempoten',
            'payload',
            'rollback',
            'foreign key',
            'cascade',
            'invariant',
            'sqlstate',
            'derived balance',
            'restricted grammar',
            'no eval',
        ];

        foreach (array_merge($this->detailScreens(), $this->listScreens()) as [$label, $url, $step]) {
            $html = strtolower((string) $this->get($url)->assertOk()->getContent());

            foreach ($banned as $term) {
                $this->assertFalse(
                    str_contains($html, strtolower($term)),
                    "Jargon '{$term}' is visible on {$label} ({$url})"
                );
            }
        }
    }

    /**
     * The 14 list screens named in gap G3 of agent/phase-33-spec.md.
     *
     * @return array<int, array{0: string, 1: string, 2: string|null}>
     */
    private function listScreens(): array
    {
        return [
            ['bom list', route('bom.index'), null],
            ['approvals list', route('approvals.index'), null],
            ['notifications list', route('notifications.index'), null],
            ['formulas list', route('formulas.index'), null],
            ['handbooks', route('handbooks.index'), null],
            ['customers', route('masters.customers.index'), null],
            ['suppliers', route('masters.suppliers.index'), null],
            ['onboarding', route('onboarding.index'), null],
            ['production stages', route('production.stages.index'), null],
            ['quality holds', route('quality.holds.index'), null],
            ['quality standards', route('quality.standards.index'), null],
            ['reports list', route('reports.index'), null],
            ['wip board', route('wip.board.index'), null],
            ['wip routes', route('wip.routes.index'), null],
        ];
    }

    private function parseHtml(string $html): \DOMDocument
    {
        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $doc;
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
