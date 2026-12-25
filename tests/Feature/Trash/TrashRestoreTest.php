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

namespace Tests\Feature\Trash;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XRetentionSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\TrashService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class TrashRestoreTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    private User $adminB;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake(TrashService::BACKUP_DISK);

        $this->companyA = Company::create(['code' => 'COMA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'COMB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->adminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->adminB->assignRole('admin');

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_soft_deleted_record_appears_in_trash_and_restores_intact(): void
    {
        $this->assertTrue(Schema::connection(config('superadmin.connection'))->hasTable('x_retention_settings'));

        $supplier = Supplier::create([
            'company_id' => $this->companyA->id,
            'code' => 'SUP-TRASH1',
            'name' => 'Trashable Yarn Co',
            'is_active' => true,
        ]);
        $supplier->delete();

        $this->assertNull(Supplier::where('code', 'SUP-TRASH1')->first());

        $this->actingAs($this->adminA)
            ->get(route('trash.index'))
            ->assertOk()
            ->assertSee('SUP-TRASH1')
            ->assertSee('Trashable Yarn Co');

        $this->actingAs($this->adminA)
            ->post(route('trash.restore', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertRedirect(route('trash.index'));

        $restored = Supplier::where('code', 'SUP-TRASH1')->first();
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
    }

    public function test_force_delete_requires_backup_and_keeps_permanent_json_file(): void
    {
        $supplier = Supplier::create([
            'company_id' => $this->companyA->id,
            'code' => 'SUP-PERM1',
            'name' => 'Permanent Delete Yarn',
            'is_active' => true,
        ]);
        $supplier->delete();

        $service = app(TrashService::class);

        try {
            $service->forceDeleteWithBackup('supplier', $supplier->id, $this->companyA->id, $this->adminA, 'trash-backups/missing/none.json');
            $this->fail('Expected forceDeleteWithBackup to refuse when backup file does not exist.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('backup', strtolower($e->getMessage()));
        }

        $this->assertNotNull(Supplier::withTrashed()->find($supplier->id));

        $this->actingAs($this->adminA)
            ->delete(route('trash.force-delete', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertRedirect(route('trash.index'));

        $this->assertNull(Supplier::withTrashed()->find($supplier->id));

        $backupPath = $service->findExistingBackupPath($this->companyA->id, 'supplier', $supplier->id);
        $this->assertNotNull($backupPath);
        Storage::disk(TrashService::BACKUP_DISK)->assertExists($backupPath);

        $payload = json_decode(Storage::disk(TrashService::BACKUP_DISK)->get($backupPath), true);
        $this->assertSame('SUP-PERM1', $payload['record']['code']);

        $relative = ltrim(str_replace(TrashService::BACKUP_ROOT."/{$this->companyA->id}/", '', $backupPath), '/');
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.backups.download', [$this->companyA, 'file' => $relative]))
            ->assertOk();
    }

    public function test_trash_purge_respects_retention_days_and_missing_backup_guard(): void
    {
        XRetentionSetting::create([
            'company_id' => $this->companyA->id,
            'trash_days' => 15,
            'updated_by' => $this->superAdmin->id,
        ]);

        $recent = Supplier::create(['company_id' => $this->companyA->id, 'code' => 'SUP-REC', 'name' => 'Recent', 'is_active' => true]);
        $recent->delete();
        $recent->forceFill(['deleted_at' => now()->subDays(5)])->saveQuietly();

        $oldNoBackup = Supplier::create(['company_id' => $this->companyA->id, 'code' => 'SUP-NOBKP', 'name' => 'Old No Backup', 'is_active' => true]);
        $oldNoBackup->delete();
        $oldNoBackup->forceFill(['deleted_at' => now()->subDays(25)])->saveQuietly();

        $oldWithBackup = Supplier::create(['company_id' => $this->companyA->id, 'code' => 'SUP-BKP', 'name' => 'Old With Backup', 'is_active' => true]);
        $oldWithBackup->delete();
        $oldWithBackup->forceFill(['deleted_at' => now()->subDays(25)])->saveQuietly();

        $service = app(TrashService::class);
        $backupPath = $service->createBackup('supplier', $oldWithBackup->id, $this->companyA->id, $this->superAdmin);

        $this->artisan('trash:purge', ['--company' => $this->companyA->id])->assertSuccessful();

        $this->assertNotNull(Supplier::withTrashed()->find($recent->id));
        $this->assertNotNull(Supplier::withTrashed()->find($oldNoBackup->id));
        $this->assertNull(Supplier::withTrashed()->find($oldWithBackup->id));
        Storage::disk(TrashService::BACKUP_DISK)->assertExists($backupPath);

        $this->assertTrue(
            XControlAudit::query()
                ->where('company_id', $this->companyA->id)
                ->where('control_area', 'retention')
                ->where('action', 'trash.purged')
                ->exists()
        );
    }

    public function test_cross_company_isolation_and_superadmin_gate_on_retention(): void
    {
        $supplierB = Supplier::create([
            'company_id' => $this->companyB->id,
            'code' => 'SUP-BETA1',
            'name' => 'Beta Only Supplier',
            'is_active' => true,
        ]);
        $supplierB->delete();

        $this->actingAs($this->adminA)
            ->get(route('trash.index'))
            ->assertOk()
            ->assertDontSee('SUP-BETA1');

        $this->actingAs($this->adminA)
            ->post(route('trash.restore', ['type' => 'supplier', 'id' => $supplierB->id]))
            ->assertNotFound();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.retention.update', $this->companyA), [
                'trash_days' => 60,
                'reason' => 'Attempt by company admin',
            ])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->get(route('superadmin.backups.download', [$this->companyA, 'file' => 'supplier/1-test.json']))
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.retention.update', $this->companyA), [
                'trash_days' => 60,
                'reason' => 'Approved 60-day retention',
            ])
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $this->assertSame(60, app(TrashService::class)->retentionDays($this->companyA->id));
        $this->assertTrue(AuditLog::query()->where('company_id', $this->companyA->id)->exists() || XControlAudit::query()->where('action', 'retention.updated')->exists());
    }
}
