<?php

namespace Tests\Feature\Ui;

use App\Models\PurchaseOrder;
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
}
