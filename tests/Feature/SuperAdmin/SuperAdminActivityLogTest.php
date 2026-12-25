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

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PLAN Phase 21.2/21.3 — Super-Admin 3-month activity diary.
 *
 * The screen is Super-Admin only, defaults to the last 90 days, composes every
 * filter, and exports exactly the rows the active filters select — from two
 * append-only trails that are only ever read.
 */
class SuperAdminActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdminA;

    private User $superAdminB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'ACTA', 'name' => 'Activity Mill A', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'ACTB', 'name' => 'Activity Mill B', 'is_active' => true]);

        $this->superAdminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdminA->assignRole('super-admin');

        $this->superAdminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->superAdminB->assignRole('super-admin');

        $this->admin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->admin->assignRole('admin');
    }

    public function test_activity_log_is_super_admin_only(): void
    {
        $this->get(route('superadmin.activity'))->assertRedirect('/login');

        $this->actingAs($this->admin)
            ->get(route('superadmin.activity'))
            ->assertForbidden();

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity'))
            ->assertOk()
            ->assertSee('Activity log')
            ->assertSee('the last 90 days (3 months)');
    }

    public function test_super_admin_index_links_to_the_activity_log(): void
    {
        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.index'))
            ->assertOk()
            ->assertSee(route('superadmin.activity'), false);
    }

    public function test_default_window_is_three_months_and_dates_widen_it(): void
    {
        $this->controlAudit(['reason' => 'RECENT-ACTIVITY-ROW', 'created_at' => now()->subDays(2)]);
        $this->controlAudit(['reason' => 'ANCIENT-ACTIVITY-ROW', 'created_at' => now()->subDays(120)]);

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity'))
            ->assertOk()
            ->assertSee('RECENT-ACTIVITY-ROW')
            ->assertDontSee('ANCIENT-ACTIVITY-ROW');

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', [
                'date_from' => now()->subDays(200)->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('RECENT-ACTIVITY-ROW')
            ->assertSee('ANCIENT-ACTIVITY-ROW');
    }

    public function test_old_business_audit_rows_are_out_of_the_default_window_too(): void
    {
        $this->auditLog([
            'url' => 'https://erp.test/ancient-business-change',
            'created_at' => now()->subDays(150),
        ]);

        $this->auditLog([
            'url' => 'https://erp.test/recent-business-change',
            'created_at' => now()->subDays(10),
        ]);

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', ['q' => 'business-change']))
            ->assertOk()
            ->assertSee('recent-business-change')
            ->assertDontSee('ancient-business-change');

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', [
                'q' => 'business-change',
                'date_from' => now()->subDays(200)->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('ancient-business-change');
    }

    public function test_filters_compose_across_user_company_action_area_and_text(): void
    {
        $this->controlAudit([
            'company_id' => $this->companyA->id,
            'actor_id' => $this->superAdminA->id,
            'control_area' => 'profile',
            'action' => 'profile.updated',
            'reason' => 'Alpha profile tuning',
            'created_at' => now()->subDay(),
        ]);

        $this->controlAudit([
            'company_id' => $this->companyB->id,
            'actor_id' => $this->superAdminB->id,
            'control_area' => 'limits',
            'action' => 'limits.updated',
            'reason' => 'Beta limits raise',
            'created_at' => now()->subHours(5),
        ]);

        $cases = [
            [['company_id' => $this->companyA->id], 'Alpha profile tuning', 'Beta limits raise'],
            [['company_id' => $this->companyB->id], 'Beta limits raise', 'Alpha profile tuning'],
            [['user_id' => $this->superAdminA->id], 'Alpha profile tuning', 'Beta limits raise'],
            [['user_id' => $this->superAdminB->id], 'Beta limits raise', 'Alpha profile tuning'],
            [['action' => 'limits.updated'], 'Beta limits raise', 'Alpha profile tuning'],
            [['area' => 'profile'], 'Alpha profile tuning', 'Beta limits raise'],
            [['q' => 'Alpha'], 'Alpha profile tuning', 'Beta limits raise'],
            [['q' => 'Beta'], 'Beta limits raise', 'Alpha profile tuning'],
            [['date_from' => now()->subDays(3)->toDateString()], 'Beta limits raise', null],
        ];

        foreach ($cases as [$filters, $expected, $unexpected]) {
            $response = $this->actingAs($this->superAdminA)
                ->get(route('superadmin.activity', $filters))
                ->assertOk()
                ->assertSee($expected);

            if ($unexpected !== null) {
                $response->assertDontSee($unexpected);
            }
        }
    }

    public function test_a_combined_filter_that_matches_nothing_shows_the_empty_state(): void
    {
        // The marker lives in the row's payload, never in the search box, so
        // its absence proves the row itself was filtered out.
        $this->controlAudit([
            'reason' => 'A row the combined filters must hide',
            'after_state' => ['marker' => 'ROW-MUST-NOT-APPEAR'],
        ]);

        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', [
                'company_id' => $this->companyB->id,
                'q' => 'A row the combined filters must hide',
            ]))
            ->assertOk()
            ->assertSee('No activity in this window')
            ->assertDontSee('ROW-MUST-NOT-APPEAR');

        // Sanity: the same search without the company filter does find it.
        $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', ['q' => 'A row the combined filters must hide']))
            ->assertOk()
            ->assertSee('ROW-MUST-NOT-APPEAR');
    }

    public function test_csv_export_carries_exactly_the_filtered_rows(): void
    {
        $this->controlAudit(['company_id' => $this->companyA->id, 'reason' => 'CSV-ALPHA-TRACE']);
        $this->controlAudit(['company_id' => $this->companyB->id, 'reason' => 'CSV-BETA-TRACE']);
        $this->controlAudit(['company_id' => $this->companyA->id, 'reason' => 'CSV-OLD-TRACE', 'created_at' => now()->subDays(120)]);

        $all = $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', ['export' => 'csv']))
            ->assertOk()
            ->assertHeader('content-disposition')
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $all->streamedContent();

        $this->assertStringContainsString('When,Source,Who,Company,Action,Area,Summary,IP', $csv);
        $this->assertStringContainsString('CSV-ALPHA-TRACE', $csv);
        $this->assertStringContainsString('CSV-BETA-TRACE', $csv);
        $this->assertStringNotContainsString('CSV-OLD-TRACE', $csv);

        $filtered = $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity', ['export' => 'csv', 'company_id' => $this->companyA->id]))
            ->assertOk();

        $filteredCsv = $filtered->streamedContent();

        $this->assertStringContainsString('CSV-ALPHA-TRACE', $filteredCsv);
        $this->assertStringNotContainsString('CSV-BETA-TRACE', $filteredCsv);
    }

    public function test_business_changes_are_merged_with_platform_decisions_in_one_feed(): void
    {
        $this->controlAudit(['reason' => 'PLATFORM-SIDE-ROW']);
        $this->auditLog(['url' => 'https://erp.test/business-side-row']);

        $response = $this->actingAs($this->superAdminA)
            ->get(route('superadmin.activity'))
            ->assertOk();

        $response->assertSee('PLATFORM-SIDE-ROW');
        $response->assertSee('business-side-row');
        $response->assertSee('Platform');
        $response->assertSee('Business');
        // Plain-English before → after, not a raw JSON blob.
        $response->assertSee('business_mode: (none) → b2b_wholesale');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function controlAudit(array $overrides = []): XControlAudit
    {
        return XControlAudit::query()->create(array_merge([
            'company_id' => $this->companyA->id,
            'actor_id' => $this->superAdminA->id,
            'control_area' => 'profile',
            'action' => 'profile.updated',
            'before_state' => null,
            'after_state' => ['business_mode' => 'b2b_wholesale'],
            'reason' => 'A control change',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDay(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function auditLog(array $overrides = []): AuditLog
    {
        $log = new AuditLog(array_merge([
            'company_id' => $this->companyA->id,
            'user_id' => $this->superAdminA->id,
            'auditable_type' => 'App\Models\Product',
            'auditable_id' => 4242,
            'action' => 'updated',
            'before' => null,
            'after' => null,
            'changed' => ['sku', 'name'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'url' => 'https://erp.test/business-change',
        ], $overrides));

        // created_at is not mass assignable — set it directly so the 3-month
        // window can be exercised without a time-travel helper.
        if (array_key_exists('created_at', $overrides)) {
            $log->created_at = $overrides['created_at'];
        }

        $log->save();

        return $log;
    }
}
