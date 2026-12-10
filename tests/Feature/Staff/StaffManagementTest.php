<?php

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
 * PLAN Phase 22.1 — staff schema & models.
 *
 * Pins the three tables, company-scoped codes, the optional login link,
 * the derived `net` invariant (basic + allowances − deductions), the
 * negative-money guard, one salary row per person per month, audit-trail
 * coverage, and the RESTRICT that keeps pay history alive.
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
