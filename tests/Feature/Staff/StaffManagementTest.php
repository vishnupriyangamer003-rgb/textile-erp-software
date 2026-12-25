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

namespace Tests\Feature\Staff;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\StaffSalary;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * PLAN Phase 22 — staff management (22.1 schema & models, 22.2 module over
 * HTTP, 22.3 detail page / role form / company split).
 *
 * Pins the three tables, company-scoped codes, the optional login link,
 * the derived `net` invariant (basic + allowances − deductions), the
 * negative-money guard, one salary row per person per month, audit-trail
 * coverage, the RESTRICT that keeps pay history alive, the permission
 * matrix over HTTP, the role-assignment guard (never super-admin), the
 * delete-becomes-deactivate rule and the Super-Admin-only company split.
 */
class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'STFA', 'name' => 'Staff Mill A', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'STFB', 'name' => 'Staff Mill B', 'is_active' => true]);

        $this->admin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->admin->assignRole('admin');
    }

    public function test_staff_tables_exist_with_the_planned_columns(): void
    {
        foreach (['staff', 'staff_salaries', 'staff_expenses'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} table missing");
        }

        foreach ([
            'staff' => ['company_id', 'user_id', 'code', 'name', 'phone', 'designation', 'join_date', 'is_active'],
            'staff_salaries' => ['staff_id', 'period_ym', 'basic', 'allowances', 'deductions', 'net', 'paid_on', 'notes', 'created_by'],
            'staff_expenses' => ['staff_id', 'spent_on', 'category', 'amount', 'note', 'created_by'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} missing");
            }
        }
    }

    public function test_staff_code_is_unique_per_company_but_repeats_across_companies(): void
    {
        Staff::create($this->staffRow($this->companyA, 'WELDER1'));

        // Same code in another company is fine — codes are per-tenant.
        Staff::create($this->staffRow($this->companyB, 'WELDER1'));

        $this->assertSame(1, Staff::forCompany($this->companyA->id)->count());

        try {
            Staff::create($this->staffRow($this->companyA, 'WELDER1'));
            $this->fail('Duplicate staff code was accepted inside one company.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_staff_is_tracked_without_a_login_and_links_to_one_when_it_exists(): void
    {
        $floorWorker = Staff::create($this->staffRow($this->companyA, 'NOLOGIN'));

        $this->assertNull($floorWorker->user_id);
        $this->assertNull($floorWorker->user);
        $this->assertDatabaseHas('staff', ['code' => 'NOLOGIN', 'user_id' => null]);

        $login = User::factory()->create(['company_id' => $this->companyA->id]);
        $linked = Staff::create($this->staffRow($this->companyA, 'LINKED', ['user_id' => $login->id]));

        $this->assertTrue($linked->user->is($login));
    }

    public function test_salary_net_is_always_derived_from_basic_allowances_and_deductions(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'MILLER1'));

        $salary = StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2026-12',
            'basic' => 25000,
            'allowances' => 2000,
            'deductions' => 3000,
            // A hand-typed net must be ignored: the formula wins.
            'net' => 999999,
            'created_by' => $this->admin->id,
        ]);

        $this->assertSame('24000.00', (string) $salary->net);

        // Zero allowances/deductions still nets the basic.
        $plain = StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2027-01',
            'basic' => 18000,
            'created_by' => $this->admin->id,
        ]);

        $this->assertSame('18000.00', (string) $plain->net);
    }

    public function test_negative_money_fields_are_refused_at_the_model_layer(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'GUARDED'));

        try {
            StaffSalary::create([
                'staff_id' => $staff->id,
                'period_ym' => '2026-12',
                'basic' => 20000,
                'deductions' => -500,   // the classic payroll typo
                'created_by' => $this->admin->id,
            ]);
            $this->fail('A negative deduction reached the database.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Deductions', $e->getMessage());
        }

        $this->assertSame(0, StaffSalary::count());

        try {
            StaffSalary::create([
                'staff_id' => $staff->id,
                'period_ym' => '2026-12',
                'basic' => -1,
                'created_by' => $this->admin->id,
            ]);
            $this->fail('A negative basic reached the database.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_one_salary_row_per_person_per_month_is_enforced(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'MONTHLY'));

        StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2026-12',
            'basic' => 20000,
            'created_by' => $this->admin->id,
        ]);

        try {
            StaffSalary::create([
                'staff_id' => $staff->id,
                'period_ym' => '2026-12',   // same month again (double-click / resubmit)
                'basic' => 20000,
                'created_by' => $this->admin->id,
            ]);
            $this->fail('A second salary row for the same month was accepted.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertSame(1, StaffSalary::count());
    }

    public function test_staff_and_payroll_writes_land_in_the_audit_trail(): void
    {
        $this->actingAs($this->admin);

        $staff = Staff::create($this->staffRow($this->companyA, 'AUDITED'));

        StaffExpense::create([
            'staff_id' => $staff->id,
            'spent_on' => now()->toDateString(),
            'category' => 'canteen',
            'amount' => 120.50,
            'created_by' => $this->admin->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'staff',
            'auditable_id' => $staff->id,
            'action' => 'created',
            'company_id' => $this->companyA->id,
        ]);

        $this->assertSame(
            1,
            AuditLog::where('auditable_type', 'staff_expense')->where('action', 'created')->count(),
        );
    }

    public function test_staff_with_pay_history_cannot_be_hard_deleted(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'HISTORY'));

        StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2026-11',
            'basic' => 20000,
            'created_by' => $this->admin->id,
        ]);

        // The FK RESTRICT is the backstop behind the "deactivate instead"
        // rule of Phase 22.3: pay history must outlive the active record.
        try {
            $staff->delete();
            $this->fail('A staff member with salary history was hard deleted.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'is_active' => true]);
    }

    // ------------------------------------------------- Phase 22.2 over HTTP

    public function test_sidebar_offers_staff_only_to_logins_with_the_permission(): void
    {
        $viewer = User::factory()->create(['company_id' => $this->companyA->id]);
        $viewer->assignRole('viewer');

        $this->actingAs($viewer)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(route('staff.index'), false);

        // A login without any role holds no staff.view, so no link renders.
        $bare = User::factory()->create(['company_id' => $this->companyA->id]);

        $this->actingAs($bare)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee(route('staff.index'), false);
    }

    public function test_viewer_can_read_staff_but_never_write(): void
    {
        Staff::create($this->staffRow($this->companyA, 'STF-READ'));

        $viewer = User::factory()->create(['company_id' => $this->companyA->id]);
        $viewer->assignRole('viewer');

        $this->actingAs($viewer)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('STF-READ');

        $this->actingAs($viewer)->get(route('staff.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('staff.store'), ['code' => 'NOPE1', 'name' => 'Nope'])->assertForbidden();
        $this->actingAs($viewer)->put(route('staff.update', Staff::first()), ['name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('staff.destroy', Staff::first()))->assertForbidden();
    }

    public function test_operator_creates_staff_but_only_delete_roles_can_remove_them(): void
    {
        $operator = User::factory()->create(['company_id' => $this->companyA->id]);
        $operator->assignRole('operator');

        $this->actingAs($operator)
            ->post(route('staff.store'), ['code' => 'OP-WELDER', 'name' => 'Operator Added'])
            ->assertRedirect(route('staff.index'));

        $this->assertDatabaseHas('staff', ['code' => 'OP-WELDER', 'company_id' => $this->companyA->id]);

        $created = Staff::where('code', 'OP-WELDER')->firstOrFail();

        // operator has no staff.delete.
        $this->actingAs($operator)->delete(route('staff.destroy', $created))->assertForbidden();

        // manager holds staff.delete (ROLE_MODULE_EXTRA) — no history → hard delete.
        $manager = User::factory()->create(['company_id' => $this->companyA->id]);
        $manager->assignRole('manager');

        $this->actingAs($manager)
            ->delete(route('staff.destroy', $created))
            ->assertRedirect(route('staff.index'));

        $this->assertDatabaseMissing('staff', ['id' => $created->id]);
    }

    public function test_salary_and_expense_forms_validate_and_land_in_the_database(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'STF-PAY'));
        $admin = $this->admin;

        // Happy path: net is derived server-side.
        $this->actingAs($admin)
            ->post(route('staff.salaries.store', $staff), [
                'period_ym' => '2026-12',
                'basic' => 25000,
                'allowances' => 2000,
                'deductions' => 3000,
                'paid_on' => now()->toDateString(),
            ])
            ->assertRedirect(route('staff.show', $staff));

        $this->assertDatabaseHas('staff_salaries', [
            'staff_id' => $staff->id,
            'period_ym' => '2026-12',
            'net' => 24000,
        ]);

        // Double-click on the same month: friendly validation error, one row.
        $this->actingAs($admin)
            ->from(route('staff.index'))
            ->post(route('staff.salaries.store', $staff), [
                'period_ym' => '2026-12',
                'basic' => 25000,
            ])
            ->assertRedirect(route('staff.index'))
            ->assertSessionHasErrors('period_ym');

        $this->assertSame(1, StaffSalary::count());

        // Negative deductions are refused by validation too (model guard is the backstop).
        $this->actingAs($admin)
            ->post(route('staff.salaries.store', $staff), [
                'period_ym' => '2027-01',
                'basic' => 25000,
                'deductions' => -500,
            ])
            ->assertSessionHasErrors('deductions');

        $this->assertSame(1, StaffSalary::count());

        // Expense: positive amount lands; zero does not.
        $this->actingAs($admin)
            ->post(route('staff.expenses.store', $staff), [
                'spent_on' => now()->toDateString(),
                'category' => 'canteen',
                'amount' => 120.50,
            ])
            ->assertRedirect(route('staff.show', $staff));

        $this->assertDatabaseHas('staff_expenses', ['staff_id' => $staff->id, 'category' => 'canteen', 'amount' => 120.5]);

        $this->actingAs($admin)
            ->post(route('staff.expenses.store', $staff), [
                'spent_on' => now()->toDateString(),
                'category' => 'canteen',
                'amount' => 0,
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(1, StaffExpense::count());
    }

    public function test_cross_company_staff_records_are_forbidden_everywhere(): void
    {
        $foreign = Staff::create($this->staffRow($this->companyB, 'STF-FOREIGN'));

        $this->actingAs($this->admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertDontSee('STF-FOREIGN');

        $this->actingAs($this->admin)->get(route('staff.edit', $foreign))->assertForbidden();
        $this->actingAs($this->admin)->put(route('staff.update', $foreign), ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('staff.destroy', $foreign))->assertForbidden();
        $this->actingAs($this->admin)
            ->post(route('staff.salaries.store', $foreign), ['period_ym' => '2026-12', 'basic' => 100])
            ->assertForbidden();
        $this->actingAs($this->admin)
            ->post(route('staff.expenses.store', $foreign), ['spent_on' => now()->toDateString(), 'category' => 'x', 'amount' => 5])
            ->assertForbidden();

        $this->assertDatabaseMissing('staff_salaries', ['staff_id' => $foreign->id]);
    }

    // ------------------------------------------------- Phase 22.3 detail page

    public function test_detail_page_shows_profile_salary_and_expense_history(): void
    {
        $login = User::factory()->create(['company_id' => $this->companyA->id]);
        $login->assignRole('viewer');

        $staff = Staff::create($this->staffRow($this->companyA, 'STF-SHOW', ['user_id' => $login->id]));

        StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2026-11',
            'basic' => 20000,
            'allowances' => 1000,
            'deductions' => 500,
            'paid_on' => '2026-11-30',
            'created_by' => $this->admin->id,
        ]);

        StaffExpense::create([
            'staff_id' => $staff->id,
            'spent_on' => '2026-11-12',
            'category' => 'advance',
            'amount' => 500,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('staff.show', $staff))
            ->assertOk()
            ->assertSee('STF-SHOW')
            ->assertSee($staff->name)
            ->assertSee('Salary history')
            ->assertSee('2026-11')
            ->assertSee('20,500.00')   // derived net of 20000 + 1000 − 500
            ->assertSee('advance')
            ->assertSee('Role assignment')
            ->assertSee('Role: viewer');
    }

    public function test_a_linked_login_never_gains_super_admin_from_the_staff_screen(): void
    {
        $login = User::factory()->create(['company_id' => $this->companyA->id]);
        $login->assignRole('viewer');

        $staff = Staff::create($this->staffRow($this->companyA, 'STF-ROLE', ['user_id' => $login->id]));

        // Super-Admin is not even offered as a choice.
        $this->actingAs($this->admin)
            ->get(route('staff.show', $staff))
            ->assertOk()
            ->assertDontSee('>super-admin<');

        // Posting it anyway is a validation error, and the role never lands.
        $this->actingAs($this->admin)
            ->from(route('staff.show', $staff))
            ->post(route('staff.role.update', $staff), ['role' => 'super-admin'])
            ->assertRedirect(route('staff.show', $staff))
            ->assertSessionHasErrors('role');

        $this->assertSame('viewer', $login->fresh()->roles->first()?->name);

        // The allowed path works: viewer → manager.
        $this->actingAs($this->admin)
            ->post(route('staff.role.update', $staff), ['role' => 'manager'])
            ->assertRedirect(route('staff.show', $staff));

        $this->assertSame('manager', $login->fresh()->roles->first()?->name);
    }

    public function test_role_assignment_needs_a_linked_login(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'STF-NOLOGIN'));

        $this->actingAs($this->admin)
            ->post(route('staff.role.update', $staff), ['role' => 'operator'])
            ->assertSessionHas('error');

        $this->assertNull($staff->fresh()->user_id);
    }

    public function test_only_super_admin_sees_every_companys_staff(): void
    {
        Staff::create($this->staffRow($this->companyA, 'OWN-PERSON'));
        Staff::create($this->staffRow($this->companyB, 'FOREIGN-PERSON'));

        $root = User::factory()->create(['company_id' => null]);
        $root->assignRole('super-admin');

        // Super-Admin: "All companies" widens the list, "This company" narrows it.
        $this->actingAs($root)
            ->get(route('staff.index', ['scope' => 'all']))
            ->assertOk()
            ->assertSee('OWN-PERSON')
            ->assertSee('FOREIGN-PERSON')
            ->assertSee('All companies');

        $this->actingAs($root)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('OWN-PERSON')
            ->assertDontSee('FOREIGN-PERSON');

        // A company user's ?scope=all is silently ignored — no widening.
        $this->actingAs($this->admin)
            ->get(route('staff.index', ['scope' => 'all']))
            ->assertOk()
            ->assertSee('OWN-PERSON')
            ->assertDontSee('FOREIGN-PERSON')
            ->assertDontSee('All companies');
    }

    public function test_deleting_a_person_with_history_deactivates_them_over_http(): void
    {
        $staff = Staff::create($this->staffRow($this->companyA, 'STF-KEEP'));

        StaffSalary::create([
            'staff_id' => $staff->id,
            'period_ym' => '2026-12',
            'basic' => 10000,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('staff.destroy', $staff))
            ->assertSessionHas('success');

        $row = $staff->fresh();

        $this->assertFalse($row->is_active, 'History exists — the row must be switched off, not dropped.');
        $this->assertSame(1, StaffSalary::where('staff_id', $staff->id)->count());

        // A person with no history really is removable.
        $fresh = Staff::create($this->staffRow($this->companyA, 'STF-GONE'));

        $this->actingAs($this->admin)
            ->delete(route('staff.destroy', $fresh))
            ->assertRedirect(route('staff.index'));

        $this->assertDatabaseMissing('staff', ['id' => $fresh->id]);
    }

    public function test_manager_holds_full_staff_crud(): void
    {
        $manager = User::factory()->create(['company_id' => $this->companyA->id]);
        $manager->assignRole('manager');

        // create
        $this->actingAs($manager)
            ->post(route('staff.store'), ['code' => 'MGR-ONE', 'name' => 'Manager Added'])
            ->assertRedirect(route('staff.index'));

        $staff = Staff::where('code', 'MGR-ONE')->firstOrFail();

        // update (the form always posts the full record, code included)
        $this->actingAs($manager)
            ->put(route('staff.update', $staff), [
                'code' => 'MGR-ONE',
                'name' => 'Manager Renamed',
                'designation' => 'Supervisor',
            ])
            ->assertRedirect(route('staff.index'));

        $this->assertSame('Manager Renamed', $staff->fresh()->name);

        // read
        $this->actingAs($manager)->get(route('staff.show', $staff))->assertOk();

        // delete (no history → hard delete; ROLE_MODULE_EXTRA grants manager staff.delete)
        $this->actingAs($manager)
            ->delete(route('staff.destroy', $staff))
            ->assertRedirect(route('staff.index'));

        $this->assertDatabaseMissing('staff', ['id' => $staff->id]);
    }

    public function test_monthly_salary_register_bulk_generation_mark_paid_update_delete_and_payslip(): void
    {
        $activeWithDefault = Staff::create($this->staffRow($this->companyA, 'PAY-1', [
            'name' => 'Suresh Weaver',
            'default_basic' => 22000,
            'default_allowances' => 2000,
            'bank_account_hint' => 'HDFC •••• 9988',
        ]));
        $activeNoDefault = Staff::create($this->staffRow($this->companyA, 'PAY-2', [
            'name' => 'Unconfigured Helper',
            'default_basic' => null,
        ]));
        $inactive = Staff::create($this->staffRow($this->companyA, 'PAY-OFF', [
            'name' => 'Inactive Staff',
            'default_basic' => 15000,
            'is_active' => false,
        ]));
        $foreign = Staff::create($this->staffRow($this->companyB, 'PAY-EXT', [
            'name' => 'Foreign Staff',
            'default_basic' => 30000,
        ]));

        // Bulk generate for 2026-12 creates only active companyA staff with default_basic > 0.
        $this->actingAs($this->admin)
            ->post(route('staff.salaries.generate'), ['period_ym' => '2026-12'])
            ->assertRedirect(route('staff.salaries.index', ['period_ym' => '2026-12']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('staff_salaries', [
            'staff_id' => $activeWithDefault->id,
            'period_ym' => '2026-12',
            'basic' => '22000.00',
            'allowances' => '2000.00',
            'net' => '24000.00',
        ]);
        $this->assertDatabaseMissing('staff_salaries', ['staff_id' => $activeNoDefault->id, 'period_ym' => '2026-12']);
        $this->assertDatabaseMissing('staff_salaries', ['staff_id' => $inactive->id, 'period_ym' => '2026-12']);
        $this->assertDatabaseMissing('staff_salaries', ['staff_id' => $foreign->id, 'period_ym' => '2026-12']);

        // Re-running generate is idempotent (no duplicate rows).
        $this->actingAs($this->admin)
            ->post(route('staff.salaries.generate'), ['period_ym' => '2026-12'])
            ->assertSessionHas('info');

        $salary = StaffSalary::where('staff_id', $activeWithDefault->id)->where('period_ym', '2026-12')->firstOrFail();

        // Register page renders KPIs and employee row, and filters by status.
        $this->actingAs($this->admin)
            ->get(route('staff.salaries.index', ['period_ym' => '2026-12', 'status' => 'unpaid']))
            ->assertOk()
            ->assertSee('Suresh Weaver')
            ->assertSee('24,000.00');

        // Update recomputes net.
        $this->actingAs($this->admin)
            ->put(route('staff.salaries.update', [$activeWithDefault, $salary]), [
                'basic' => 23000,
                'allowances' => 2000,
                'deductions' => 1000,
            ])
            ->assertRedirect();
        $this->assertSame('24000.00', $salary->fresh()->net);

        // Mark paid sets paid_on and protects row from deletion.
        $this->actingAs($this->admin)
            ->post(route('staff.salaries.mark-paid', [$activeWithDefault, $salary]), ['paid_on' => '2026-12-31'])
            ->assertRedirect();
        $this->assertSame('2026-12-31', $salary->fresh()->paid_on?->toDateString());

        $this->actingAs($this->admin)
            ->delete(route('staff.salaries.destroy', [$activeWithDefault, $salary]))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('staff_salaries', ['id' => $salary->id]);

        // Printable payslip renders cleanly.
        $this->actingAs($this->admin)
            ->get(route('staff.salaries.payslip', [$activeWithDefault, $salary]))
            ->assertOk()
            ->assertSee('Suresh Weaver')
            ->assertSee('24,000.00')
            ->assertSee('PAID');

        // Cross-company isolation on update, mark-paid, delete, and payslip.
        $foreignSalary = StaffSalary::create([
            'staff_id' => $foreign->id,
            'period_ym' => '2026-12',
            'basic' => 30000,
        ]);
        $this->actingAs($this->admin)->get(route('staff.salaries.payslip', [$foreign, $foreignSalary]))->assertForbidden();
        $this->actingAs($this->admin)->post(route('staff.salaries.mark-paid', [$foreign, $foreignSalary]))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('staff.salaries.destroy', [$foreign, $foreignSalary]))->assertForbidden();

        // Unpaid row can be deleted.
        $unpaid = StaffSalary::create([
            'staff_id' => $activeNoDefault->id,
            'period_ym' => '2026-12',
            'basic' => 12000,
        ]);
        $this->actingAs($this->admin)
            ->delete(route('staff.salaries.destroy', [$activeNoDefault, $unpaid]))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('staff_salaries', ['id' => $unpaid->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function staffRow(Company $company, string $code, array $overrides = []): array
    {
        return array_merge([
            'company_id' => $company->id,
            'user_id' => null,
            'code' => $code,
            'name' => 'Worker '.$code,
            'phone' => '9000000001',
            'designation' => 'Weaver',
            'join_date' => '2026-01-15',
            'is_active' => true,
        ], $overrides);
    }
}
