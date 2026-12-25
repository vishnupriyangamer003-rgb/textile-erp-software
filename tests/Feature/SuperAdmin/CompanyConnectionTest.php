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
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use App\Support\SuperAdmin\CompanyDatabase;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PLAN Phase 20.1 — manual per-company database configuration.
 *
 * The connection row only ever *describes* a database an operator created by
 * hand: credentials are encrypted, the probe is read-only, one company's row
 * never reaches another company's screen, and a company with no row (or a
 * switched-off one) falls back to the default database untouched.
 */
class CompanyConnectionTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'COMA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'COMB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_connection_table_exists_and_non_super_admins_are_forbidden(): void
    {
        $this->assertTrue(
            Schema::connection(config('superadmin.connection'))->hasTable('x_company_connections')
        );

        $payload = $this->validPayload();

        // Guest first: `actingAs` stays in force for the rest of the test.
        $this->post(route('superadmin.connection.update', $this->companyA), $payload)
            ->assertRedirect('/login');

        $this->actingAs($this->adminA)
            ->post(route('superadmin.connection.update', $this->companyA), $payload)
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->post(route('superadmin.connection.test', $this->companyA))
            ->assertForbidden();

        $this->assertSame(0, XCompanyConnection::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'database')->count());
    }

    public function test_password_is_stored_encrypted_and_never_reaches_audit_or_screen(): void
    {
        $secret = 'super-secret-db-password';

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload(['password' => $secret]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $row = XCompanyConnection::query()->where('company_id', $this->companyA->id)->firstOrFail();

        // Ciphertext in the column, plaintext only through the accessor.
        $this->assertNotSame($secret, $row->getRawOriginal('password'));
        $this->assertStringNotContainsString($secret, (string) $row->getRawOriginal('password'));
        $this->assertSame($secret, $row->password);

        // No audit row may carry the secret either.
        $audits = XControlAudit::query()->where('control_area', 'database')->get();
        $this->assertNotEmpty($audits);
        foreach ($audits as $audit) {
            $encoded = json_encode($audit->only(['before_state', 'after_state', 'reason']));
            $this->assertStringNotContainsString($secret, (string) $encoded);
        }

        // …and neither may the Super-Admin screen.
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertDontSee($secret)
            ->assertSee('Leave blank to keep the saved password', false);
    }

    public function test_company_a_connection_never_leaks_to_company_b(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload([
                'database' => 'textile_alpha_only',
            ]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertSee('textile_alpha_only')
            ->assertSee(XCompanyConnection::nameFor($this->companyA->id));

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.show', $this->companyB))
            ->assertOk()
            ->assertDontSee('textile_alpha_only')
            ->assertDontSee(XCompanyConnection::nameFor($this->companyA->id))
            ->assertSee('Not configured');

        // Company B has no row of its own → the default database, untouched.
        $this->assertSame(config('database.default'), CompanyDatabase::for($this->companyB->id));

        // Testing B's (unsaved) connection says so instead of touching A's.
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.test', $this->companyB))
            ->assertRedirect(route('superadmin.show', $this->companyB));

        $this->assertStringContainsString(
            'No database connection saved',
            (string) session('error'),
        );
    }

    public function test_inactive_or_missing_connection_falls_back_to_the_default(): void
    {
        $default = (string) config('database.default');

        // Nothing saved yet.
        $this->assertSame($default, CompanyDatabase::for($this->companyA->id));
        $this->assertSame($default, CompanyDatabase::for(null));

        $path = $this->makeSqliteFile('fallback');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload([
                'driver' => XCompanyConnection::DRIVER_SQLITE,
                'database' => $path,
                'is_active' => 1,
            ]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $name = XCompanyConnection::nameFor($this->companyA->id);
        $this->assertSame($name, CompanyDatabase::for($this->companyA->id));
        $this->assertSame($path, config("database.connections.{$name}.database"));
        $this->assertSame($default, CompanyDatabase::for($this->companyB->id));

        // Switch it off → the runtime entry disappears and the fallback is total.
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload([
                'driver' => XCompanyConnection::DRIVER_SQLITE,
                'database' => $path,
                'is_active' => 0,
            ]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $this->assertFalse(config()->has("database.connections.{$name}"));
        $this->assertSame($default, CompanyDatabase::for($this->companyA->id));

        @unlink($path);
    }

    public function test_connection_test_reports_ok_or_failure_without_creating_anything(): void
    {
        $path = $this->makeSqliteFile('probe');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload([
                'driver' => XCompanyConnection::DRIVER_SQLITE,
                'database' => $path,
                'is_active' => 1,
            ]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        // Happy path: SELECT 1 + table count, status persisted, audit written.
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.test', $this->companyA))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $row = XCompanyConnection::query()->where('company_id', $this->companyA->id)->firstOrFail();
        $this->assertSame(XCompanyConnection::STATUS_OK, $row->last_test_status);
        $this->assertNotNull($row->last_tested_at);
        $this->assertStringContainsString('SELECT 1 OK', (string) $row->last_test_message);
        // A real count of at least one table (sqlite also reports its own
        // internal tables, so the exact number is not pinned).
        $this->assertMatchesRegularExpression('/[1-9]\d* table\(s\) visible/', (string) $row->last_test_message);
        $this->assertStringContainsString('SELECT 1 OK', (string) session('success'));
        $this->assertTrue(
            XControlAudit::query()
                ->where('company_id', $this->companyA->id)
                ->where('control_area', 'database')
                ->where('action', 'connection.tested')
                ->exists()
        );

        // The throwaway probe connection is always torn down again.
        $probeName = 'xconn_test_'.$this->companyA->id;
        $this->assertFalse(config()->has("database.connections.{$probeName}"));

        // Failure path: a target that does not exist is reported, never created.
        $missing = $path.'.does-not-exist';

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload([
                'driver' => XCompanyConnection::DRIVER_SQLITE,
                'database' => $missing,
                'is_active' => 1,
            ]))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.test', $this->companyA))
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $row->refresh();
        $this->assertSame(XCompanyConnection::STATUS_FAILED, $row->last_test_status);
        $this->assertStringContainsString('Connection failed', (string) session('error'));
        $this->assertStringContainsString('no database was created', (string) session('error'));
        $this->assertFileDoesNotExist($missing);

        @unlink($path);
    }

    public function test_saving_requires_a_reason_and_a_supported_driver(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload(['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload(['driver' => 'oracle']))
            ->assertSessionHasErrors('driver');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.connection.update', $this->companyA), $this->validPayload(['database' => '']))
            ->assertSessionHasErrors('database');

        $this->assertSame(0, XCompanyConnection::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'driver' => XCompanyConnection::DRIVER_MYSQL,
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'textile_erp_alpha',
            'username' => 'root',
            'password' => '',
            'is_active' => 0,
            'reason' => 'Company Alpha gets its own database',
        ], $overrides);
    }

    /** Create a real sqlite file holding exactly one table, and return its path. */
    private function makeSqliteFile(string $label): string
    {
        $path = sys_get_temp_dir().'/xconn-'.$label.'-'.uniqid('', true).'.sqlite';

        // Laravel's sqlite connector refuses to create a missing file — which is
        // the same guarantee the Test Connection probe relies on — so create the
        // fixture file explicitly first.
        touch($path);

        config([
            'database.connections.xcc_fixture' => [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
            ],
        ]);

        DB::connection('xcc_fixture')
            ->getSchemaBuilder()
            ->create('alpha_table', function (Blueprint $table): void {
                $table->id();
            });

        DB::purge('xcc_fixture');

        $fixtureConnections = (array) config('database.connections', []);
        unset($fixtureConnections['xcc_fixture']);
        config(['database.connections' => $fixtureConnections]);

        $this->assertFileExists($path);

        return $path;
    }
}
