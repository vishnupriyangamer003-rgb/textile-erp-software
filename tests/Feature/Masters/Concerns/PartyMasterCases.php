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

namespace Tests\Feature\Masters\Concerns;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Shared test cases for the two party masters (PLAN Phase 2 task 2.5).
 *
 * Suppliers and customers have the same shape and the same rules, so the
 * fifteen cases live here once and each model proves them separately —
 * a regression in one screen can never hide behind the other's suite.
 *
 * Implementers supply the four hooks and call setUpPartyMasters() from setUp().
 */
trait PartyMasterCases
{
    use RefreshDatabase;

    protected Company $companyA;

    protected Company $companyB;

    /** @return class-string<Model> */
    abstract protected function partyModel(): string;

    /** Route prefix, e.g. 'masters.suppliers'. */
    abstract protected function routeBase(): string;

    /** Audit morph alias, e.g. 'supplier'. */
    abstract protected function morphAlias(): string;

    /** The order model whose existence activates the delete guard. */
    abstract protected function orderModel(): string;

    /** Whether this party carries a `payment_terms` field (suppliers only). */
    protected function hasPaymentTerms(): bool
    {
        return true;
    }

    protected function setUpPartyMasters(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Aarav Textiles', 'code' => 'PA']);
        $this->companyB = Company::create(['name' => 'Bharat Mills', 'code' => 'PB']);
    }

    // ------------------------------------------------------------- helpers

    protected function url(string $suffix = ''): string
    {
        return '/'.str_replace('.', '/', $this->routeBase()).$suffix;
    }

    protected function table(): string
    {
        $model = $this->partyModel();

        return (new $model)->getTable();
    }

    protected function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId])->save();
        $user->assignRole($role);

        return $user;
    }

    protected function adminOf(Company $company): User
    {
        return $this->userWithRole('admin', $company->id);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function makeParty(Company $company, string $code, string $name, array $overrides = []): Model
    {
        $model = $this->partyModel();

        return $model::create(array_merge([
            'company_id' => $company->id,
            'code' => $code,
            'name' => $name,
        ], $overrides));
    }

    /** @return array<string, mixed> */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'SUP-100',
            'name' => 'Kovai Yarns',
            'contact_person' => 'Ravi Kumar',
            'phone' => '+91 98765 43210',
            'email' => 'sales@kovaiyarns.test',
            'address' => '12, Textile Mill Road',
            'city' => 'Tiruppur',
            'state' => 'Tamil Nadu',
            'pincode' => '641604',
            'country' => 'India',
            'tax_number' => '33AABCD1234E1Z5',
        ], $overrides);
    }

    protected function latestParty(): Model
    {
        $model = $this->partyModel();

        return $model::query()->orderByDesc('id')->firstOrFail();
    }

    // -------------------------------------------------------------- access

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get($this->url())->assertRedirect('/login');
    }

    public function test_user_without_a_role_is_forbidden_everywhere(): void
    {
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');
        $user = User::factory()->create();

        $this->actingAs($user)->get($this->url())->assertForbidden();
        $this->actingAs($user)->get($this->url('/create'))->assertForbidden();
        $this->actingAs($user)->post($this->url(), $this->payload())->assertForbidden();
        $this->actingAs($user)->get($this->url("/{$party->id}/edit"))->assertForbidden();
        $this->actingAs($user)->put($this->url("/{$party->id}"), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete($this->url("/{$party->id}"))->assertForbidden();

        $model = $this->partyModel();
        $this->assertSame(1, $model::query()->count(), 'denied request must not mutate data');
    }

    public function test_viewer_can_read_but_cannot_create_update_or_delete(): void
    {
        $viewer = $this->userWithRole('viewer', $this->companyA->id);
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');

        $this->actingAs($viewer)->get($this->url())->assertOk();
        $this->actingAs($viewer)->get($this->url('/create'))->assertForbidden();
        $this->actingAs($viewer)->post($this->url(), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->put($this->url("/{$party->id}"), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->delete($this->url("/{$party->id}"))->assertForbidden();
    }

    public function test_operator_can_create_and_update_but_not_delete(): void
    {
        $operator = $this->userWithRole('operator', $this->companyA->id);

        $this->actingAs($operator)
            ->post($this->url(), $this->payload())
            ->assertRedirect($this->url())
            ->assertSessionHas('success');

        $party = $this->latestParty();
        $this->assertSame($this->companyA->id, $party->company_id);
        $this->assertTrue($party->is_active);

        $this->actingAs($operator)
            ->put($this->url("/{$party->id}"), $this->payload(['name' => 'Renamed Yarns']))
            ->assertRedirect($this->url())
            ->assertSessionHas('success');

        $this->assertSame('Renamed Yarns', $party->fresh()->name);

        $this->actingAs($operator)->delete($this->url("/{$party->id}"))->assertForbidden();
    }

    // ---------------------------------------------------------- validation

    public function test_code_is_required_unique_uppercased_and_scoped_to_the_company(): void
    {
        $admin = $this->adminOf($this->companyA);

        // Required
        $this->actingAs($admin)->post($this->url(), ['name' => 'No Code'])
            ->assertSessionHasErrors('code');

        // Uppercased + free of spaces in the code
        $this->actingAs($admin)->post($this->url(), $this->payload(['code' => 'sup-1']))
            ->assertSessionHasNoErrors();
        $this->assertSame('SUP-1', $this->latestParty()->code);

        $this->actingAs($admin)->post($this->url(), $this->payload(['code' => 'A 1']))
            ->assertSessionHasErrors('code');

        // Duplicate inside company A → rejected
        $this->actingAs($admin)->post($this->url(), $this->payload(['code' => 'SUP-1', 'name' => 'Clone']))
            ->assertSessionHasErrors('code');

        // Same code inside company B → allowed
        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->post($this->url(), $this->payload(['code' => 'SUP-1', 'name' => 'Other tenant']))
            ->assertSessionHasNoErrors();

        $model = $this->partyModel();
        $this->assertSame(2, $model::query()->where('code', 'SUP-1')->count());
    }

    public function test_duplicate_code_is_rejected_with_a_field_error(): void
    {
        $admin = $this->adminOf($this->companyA);
        $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');

        $this->actingAs($admin)
            ->post($this->url(), $this->payload(['code' => 'SUP-1']))
            ->assertSessionHasErrors('code');

        $model = $this->partyModel();
        $this->assertSame(1, $model::query()->count());
    }

    public function test_edit_form_is_prefilled(): void
    {
        $admin = $this->adminOf($this->companyA);
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns', [
            'payment_terms' => '30 days after receipt',
        ]);

        $response = $this->actingAs($admin)->get($this->url("/{$party->id}/edit"));

        $response->assertOk();
        $response->assertSee('SUP-1');
        $response->assertSee('Sri Dhanalakshmi Yarns');

        if ($this->hasPaymentTerms()) {
            $response->assertSee('Payment terms');
        } else {
            $response->assertDontSee('Payment terms');
        }
    }

    public function test_form_pages_render_for_an_admin(): void
    {
        $admin = $this->adminOf($this->companyA);

        $this->actingAs($admin)->get($this->url('/create'))->assertOk();
        $this->actingAs($admin)->get($this->url())
            ->assertOk()
            ->assertSee(route($this->routeBase().'.index'), false);
    }

    // ------------------------------------------------------- scope isolation

    public function test_list_only_shows_the_current_company(): void
    {
        $admin = $this->adminOf($this->companyA);
        $this->makeParty($this->companyA, 'SUP-1', 'Alpha Supplier');
        $this->makeParty($this->companyB, 'SUP-2', 'Beta Supplier');

        $response = $this->actingAs($admin)->get($this->url());

        $response->assertOk();
        $response->assertSee('Alpha Supplier');
        $response->assertDontSee('Beta Supplier');
    }

    public function test_cross_company_record_urls_are_forbidden(): void
    {
        $admin = $this->adminOf($this->companyA);
        $foreign = $this->makeParty($this->companyB, 'SUP-2', 'Beta Supplier');

        $this->actingAs($admin)->get($this->url("/{$foreign->id}/edit"))->assertForbidden();
        $this->actingAs($admin)->put($this->url("/{$foreign->id}"), $this->payload())->assertForbidden();
        $this->actingAs($admin)->delete($this->url("/{$foreign->id}"))->assertForbidden();

        $this->assertSame('Beta Supplier', $foreign->fresh()->name);
        $this->assertNull($foreign->fresh()->deleted_at);
    }

    // ------------------------------------------------------ deactivate/delete

    public function test_inactive_record_is_out_of_the_active_scope_but_listed(): void
    {
        $admin = $this->adminOf($this->companyA);
        $this->makeParty($this->companyA, 'SUP-1', 'Active Vendor');
        $this->makeParty($this->companyA, 'SUP-2', 'Dormant Vendor', ['is_active' => false]);

        $model = $this->partyModel();
        $this->assertSame(1, $model::query()->active()->count());

        $response = $this->actingAs($admin)->get($this->url());

        $response->assertOk();
        $response->assertSee('Dormant Vendor');
        $response->assertSee('Inactive');
    }

    public function test_delete_soft_deletes_and_hides_the_row_from_the_index(): void
    {
        $admin = $this->adminOf($this->companyA);
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');

        $this->actingAs($admin)->delete($this->url("/{$party->id}"))->assertSessionHas('success');

        $this->assertSoftDeleted($this->table(), ['id' => $party->id]);

        // Query (not fresh()) — fresh() bypasses global scopes, so it still sees the trashed row.
        $model = $this->partyModel();
        $this->assertNull(
            $model::query()->find($party->id),
            'a trashed party must not be visible to normal queries',
        );

        $response = $this->actingAs($admin)->get($this->url());
        $response->assertOk();
        $response->assertDontSee('Sri Dhanalakshmi Yarns');
    }

    public function test_soft_deleted_code_stays_reserved(): void
    {
        $admin = $this->adminOf($this->companyA);
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');

        $this->actingAs($admin)->delete($this->url("/{$party->id}"))->assertSessionHas('success');

        $this->actingAs($admin)
            ->post($this->url(), $this->payload(['code' => 'SUP-1', 'name' => 'Replacement vendor']))
            ->assertSessionHasErrors('code');

        $model = $this->partyModel();
        $this->assertSame(1, $model::withTrashed()->count());
        $this->assertSame(0, $model::query()->count());
    }

    public function test_delete_guard_is_inert_until_orders_exist(): void
    {
        $admin = $this->adminOf($this->companyA);
        $party = $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns');

        $this->assertFalse(
            class_exists($this->orderModel()),
            'the order model does not exist yet — the delete guard must stay inert, not block deletes',
        );
        $this->assertFalse($party->hasChildren());

        $this->actingAs($admin)->delete($this->url("/{$party->id}"))->assertSessionHas('success');
        $this->assertSoftDeleted($this->table(), ['id' => $party->id]);
    }

    // ---------------------------------------------------------------- search

    public function test_search_matches_name_code_and_contact_person(): void
    {
        $admin = $this->adminOf($this->companyA);
        $this->makeParty($this->companyA, 'SUP-1', 'Sri Dhanalakshmi Yarns', ['contact_person' => 'Ravi Kumar']);
        $this->makeParty($this->companyA, 'SUP-2', 'Kovai Dyes', ['contact_person' => 'Meena Sundaram']);
        $this->makeParty($this->companyA, 'SUP-3', 'Texmac Spares');

        $byName = $this->actingAs($admin)->get($this->url().'?q=Dhanalakshmi');
        $byName->assertOk();
        $byName->assertSee('Sri Dhanalakshmi Yarns');
        $byName->assertDontSee('Kovai Dyes');

        $byCode = $this->actingAs($admin)->get($this->url().'?q=SUP-3');
        $byCode->assertOk();
        $byCode->assertSee('Texmac Spares');
        $byCode->assertDontSee('Sri Dhanalakshmi Yarns');

        $byContact = $this->actingAs($admin)->get($this->url().'?q=Meena');
        $byContact->assertOk();
        $byContact->assertSee('Kovai Dyes');
        $byContact->assertDontSee('Texmac Spares');

        $miss = $this->actingAs($admin)->get($this->url().'?q=nothing-matches');
        $miss->assertOk();
        $miss->assertDontSee('Sri Dhanalakshmi Yarns');
        $miss->assertSee('No ');
    }

    // ----------------------------------------------------------------- audit

    public function test_audit_rows_are_written_for_create_update_and_delete(): void
    {
        $admin = $this->adminOf($this->companyA);

        $this->actingAs($admin)->post($this->url(), $this->payload())->assertSessionHasNoErrors();
        $party = $this->latestParty();

        $this->actingAs($admin)
            ->put($this->url("/{$party->id}"), $this->payload(['name' => 'Renamed Vendor']))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->delete($this->url("/{$party->id}"))->assertSessionHas('success');

        $rows = AuditLog::query()->forModel($party)->get();

        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing(
            ['created', 'updated', 'deleted'],
            $rows->pluck('action')->all(),
        );
        $this->assertSame($this->morphAlias(), $rows->first()->auditable_type);
    }
}
