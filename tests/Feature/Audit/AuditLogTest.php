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

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Audit trail (PLAN Phase 2 / M12): every create/update/delete of an auditable
 * model leaves one row with before / after / changed plus who, where and when.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function lastLog(Company|Branch $model): AuditLog
    {
        return AuditLog::forModel($model)->latest('id')->firstOrFail();
    }

    public function test_create_is_logged_with_actor_and_after_values(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $company = Company::create(['name' => 'Audited Mills', 'code' => 'AUD']);

        $log = $this->lastLog($company);

        $this->assertSame('created', $log->action);
        $this->assertSame('company', $log->auditable_type);
        $this->assertSame((string) $company->id, (string) $log->auditable_id);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Audited Mills', $log->after['name']);
        $this->assertNull($log->before);
        $this->assertNotNull($log->ip_address);
        $this->assertNotNull($log->url);
    }

    public function test_update_logs_before_after_and_changed_keys_only(): void
    {
        $company = Company::create(['name' => 'Old Name', 'code' => 'OLD']);
        $createdLogId = AuditLog::forModel($company)->max('id');

        $company->update(['name' => 'New Name']);

        $log = $this->lastLog($company);

        $this->assertGreaterThan($createdLogId, $log->id);
        $this->assertSame('updated', $log->action);
        $this->assertSame('Old Name', $log->before['name']);
        $this->assertSame('New Name', $log->after['name']);
        $this->assertSame(['name'], array_keys($log->changed));
        $this->assertArrayNotHasKey('code', $log->changed, 'unchanged keys must not be reported');
    }

    public function test_touching_timestamps_alone_does_not_write_noise(): void
    {
        $company = Company::create(['name' => 'Quiet', 'code' => 'QT']);
        $before = AuditLog::forModel($company)->count();

        $company->touch();

        $this->assertSame($before, AuditLog::forModel($company)->count(), 'timestamp-only saves must not audit');
    }

    public function test_delete_logs_the_full_previous_state(): void
    {
        $company = Company::create(['name' => 'Doomed', 'code' => 'DM']);
        Branch::create(['company_id' => $company->id, 'name' => 'Old Mill', 'code' => 'OM']);

        $company->delete();

        $log = AuditLog::query()
            ->where('auditable_type', 'company')
            ->where('auditable_id', $company->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('deleted', $log->action);
        $this->assertSame('Doomed', $log->before['name']);
        $this->assertNull($log->after);
    }

    public function test_company_id_is_attached_from_the_model(): void
    {
        $parent = Company::create(['name' => 'Holder', 'code' => 'HLD']);
        $branch = Branch::create(['company_id' => $parent->id, 'name' => 'Mill', 'code' => 'MIL']);

        $log = $this->lastLog($branch);

        $this->assertSame($parent->id, $log->company_id);
        $this->assertSame('branch', $log->auditable_type);
    }

    public function test_sensitive_keys_are_redacted(): void
    {
        $logger = new AuditLogger;

        $redacted = $logger->redact(['name' => 'Acme', 'password' => 'secret', 'remember_token' => null]);

        $this->assertSame('Acme', $redacted['name']);
        $this->assertSame('***redacted***', $redacted['password']);
        $this->assertNull($redacted['remember_token'], 'null stays null (no value to hide)');
    }

    public function test_the_observer_is_attached_to_every_configured_model(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $company = Company::create(['name' => 'Wire', 'code' => 'WIR']);
        Branch::create(['company_id' => $company->id, 'name' => 'Mill', 'code' => 'MIL']);

        $types = AuditLog::query()->pluck('auditable_type')->unique()->sort()->values();

        $this->assertSame(['branch', 'company'], $types->all());
    }

    public function test_audit_rows_roll_back_together_with_a_failed_transaction(): void
    {
        $before = AuditLog::count();

        try {
            DB::transaction(function () {
                Company::create(['name' => 'Rollback Me', 'code' => 'RBK']);

                throw new RuntimeException('forced failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($before, AuditLog::count(), 'audit rows must share the save transaction');
        $this->assertSame(0, Company::where('code', 'RBK')->count());
    }
}
