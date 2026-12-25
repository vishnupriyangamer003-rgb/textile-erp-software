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

namespace Tests\Feature\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * PLAN Phase 20.2 — one-click Super-Admin cache clear.
 *
 * Stale resolver snapshots must disappear the moment the button is pressed,
 * every company's immutable audit trail must record who did it, and nothing
 * that belongs to a human — sign-in, sessions, queued work — may be touched.
 */
class CacheClearTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $admin;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'CCA', 'name' => 'Cache Mill A', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'CCB', 'name' => 'Cache Mill B', 'is_active' => true]);

        $this->admin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->admin->assignRole('admin');

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_cache_clear_is_super_admin_only_and_touches_nothing_when_denied(): void
    {
        Cache::put('cacheclear.probe', 'untouched', 60);

        // Guest first: `actingAs` stays in force for the rest of the test.
        $this->post(route('superadmin.cache.clear'))
            ->assertRedirect('/login');

        $this->actingAs($this->admin)
            ->post(route('superadmin.cache.clear'))
            ->assertForbidden();

        $this->assertSame('untouched', Cache::get('cacheclear.probe'));
        $this->assertSame(
            0,
            XControlAudit::query()->where('control_area', 'maintenance')->count(),
        );
    }

    public function test_cache_clear_refreshes_stale_control_and_studio_resolver_data(): void
    {
        $companyId = $this->companyA->id;

        // Warm the persisted snapshots with the built-in defaults…
        $this->assertSame(
            'standard_mill',
            app(SuperAdminControlResolver::class)->forCompany($companyId)['business_mode'],
        );
        app(SuperAdminStudioResolver::class)->forCompany($companyId);

        $controlKey = "superadmin.controls.company.{$companyId}";
        $studioKey = "superadmin.studio.company.{$companyId}";
        $this->assertTrue(Cache::has($controlKey));
        $this->assertTrue(Cache::has($studioKey));

        // …then change the database behind the cache's back: the next read
        // without a clear would still serve the stale snapshot.
        XBusinessProfile::create([
            'company_id' => $companyId,
            'business_mode' => XBusinessProfile::MODE_B2B_WHOLESALE,
            'operational_status' => XBusinessProfile::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.cache.clear'))
            ->assertRedirect(route('superadmin.index'));

        $this->assertFalse(Cache::has($controlKey));
        $this->assertFalse(Cache::has($studioKey));

        // A resolver built after the request re-reads from the database — the
        // per-request memory of the old instance dies with that request, so the
        // persisted snapshot is the only thing that can go stale across requests.
        $this->assertSame(
            'b2b_wholesale',
            app(SuperAdminControlResolver::class)->forCompany($companyId)['business_mode'],
        );
    }

    public function test_cache_clear_logs_one_audit_row_per_company_and_keeps_sessions_alive(): void
    {
        $this->withSession(['cacheclear_probe' => 'alive']);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.cache.clear'))
            ->assertRedirect(route('superadmin.index'))
            ->assertSessionHas('success');

        $audits = XControlAudit::query()
            ->where('control_area', 'maintenance')
            ->where('action', 'cache.cleared')
            ->get();

        $this->assertSame(2, $audits->count());
        $this->assertEqualsCanonicalizing(
            [$this->companyA->id, $this->companyB->id],
            $audits->pluck('company_id')->all(),
        );

        foreach ($audits as $audit) {
            $this->assertSame($this->superAdmin->id, $audit->actor_id);
            $this->assertNotEmpty($audit->reason);
            $this->assertSame('flushed', $audit->after_state['cache'] ?? null);
        }

        // The session store is not the cache store: nobody was signed out.
        $this->assertSame('alive', session('cacheclear_probe'));

        // …and the same user is still able to work.
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.index'))
            ->assertOk();
    }
}
