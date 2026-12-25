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

namespace App\Support\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Writes and probes the per-company database connection (PLAN Phase 20.1).
 *
 * Every change lands in one transaction with an immutable x_control_audits
 * row, and the probe is strictly read-only: `SELECT 1` plus a table count over
 * information_schema / sqlite_master — never CREATE, ALTER or DROP, and never
 * against a target that does not already exist.
 */
class CompanyConnectionService
{
    /** Runtime connection name used only for the duration of one probe. */
    private const PROBE_PREFIX = 'xconn_test_';

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XCompanyConnection
    {
        $reason = $this->requireReason($reason);

        // Wrap the same connection the x_* models write to, so the row and its
        // audit land atomically even after SUPERADMIN_DB_CONNECTION is split off.
        $row = DB::connection(config('superadmin.connection'))->transaction(function () use ($company, $data, $actor, $reason, $ip): XCompanyConnection {
            $row = XCompanyConnection::query()->firstOrNew(['company_id' => $company->id]);
            $before = $row->exists ? $row->auditState() : null;

            $sqlite = ($data['driver'] ?? null) === XCompanyConnection::DRIVER_SQLITE;

            $row->fill([
                'connection_name' => XCompanyConnection::nameFor((int) $company->id),
                'driver' => (string) ($data['driver'] ?? XCompanyConnection::DRIVER_MYSQL),
                // A sqlite target has no host/user — never write NULL into the
                // NOT NULL columns, and never require them from the form.
                'host' => $sqlite ? 'localhost' : (string) ($data['host'] ?? '127.0.0.1'),
                'port' => (int) ($data['port'] ?? 3306),
                'database' => (string) $data['database'],
                'username' => $sqlite ? null : ($data['username'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? false),
                'updated_by' => $actor->id,
            ]);

            // A blank password field keeps whatever is already stored.
            if (! empty($data['password'])) {
                $row->password = (string) $data['password'];
            }

            $row->save();

            $this->recordAudit(
                $company->id,
                $actor->id,
                'database',
                $before === null ? 'created' : 'updated',
                $before,
                $row->auditState(),
                $reason,
                $ip,
            );

            return $row;
        });

        // The runtime registration follows the *committed* row: switch on →
        // register so the next query can use it; switch off → drop the entry so
        // nothing can keep opening it.
        if ($row->is_active) {
            CompanyDatabase::register($row);
        } else {
            CompanyDatabase::release($company->id);
        }

        return $row;
    }

    /**
     * Read-only probe of the saved credentials.
     *
     * @return array{ok: bool, message: string}
     */
    public function test(Company $company, User $actor, ?string $ip = null): array
    {
        $row = XCompanyConnection::query()->where('company_id', $company->id)->first();

        if ($row === null) {
            return [
                'ok' => false,
                'message' => 'No database connection saved for this company yet — save the details first, then test.',
            ];
        }

        try {
            $tables = $this->probe($row);
            $ok = true;
            $target = $row->driver === XCompanyConnection::DRIVER_SQLITE
                ? "`{$row->database}`"
                : "`{$row->database}` at {$row->host}:{$row->port}";
            $message = sprintf(
                'Connected to %s — SELECT 1 OK, %d table(s) visible. Nothing was created, changed or dropped.',
                $target,
                $tables,
            );
        } catch (Throwable $e) {
            $ok = false;
            $message = sprintf(
                'Connection failed: %s (read-only probe — no database was created, changed or dropped).',
                Str::limit($e->getMessage(), 300),
            );
        }

        // The recorded status and its audit row land together.
        DB::connection(config('superadmin.connection'))->transaction(function () use ($company, $row, $actor, $ok, $message, $ip): void {
            $row->forceFill([
                'last_tested_at' => now(),
                'last_test_status' => $ok ? XCompanyConnection::STATUS_OK : XCompanyConnection::STATUS_FAILED,
                'last_test_message' => Str::limit($message, 500),
                'updated_by' => $actor->id,
            ])->save();

            $this->recordAudit(
                $company->id,
                $actor->id,
                'database',
                'connection.tested',
                null,
                ['last_test_status' => $row->last_test_status, 'message' => $row->last_test_message],
                'Read-only connection test',
                $ip,
            );
        });

        return ['ok' => $ok, 'message' => $message];
    }

    /**
     * Open the target read-only, run `SELECT 1`, count its tables, then tear
     * the throwaway connection down again.
     *
     * @throws Throwable when the target cannot be reached
     */
    private function probe(XCompanyConnection $row): int
    {
        $name = self::PROBE_PREFIX.$row->company_id;

        if ($row->driver === XCompanyConnection::DRIVER_SQLITE && ! is_file((string) $row->database)) {
            // Refuse before Laravel's sqlite connector could create the file.
            throw new RuntimeException("SQLite file not found at {$row->database} — nothing was created.");
        }

        config(['database.connections.'.$name => CompanyDatabase::configArray($row)]);
        DB::purge($name);

        try {
            $connection = DB::connection($name);
            $connection->select('SELECT 1 AS ok');

            return $this->countTables($connection, $row);
        } finally {
            CompanyDatabase::forget($name);
        }
    }

    private function countTables(Connection $connection, XCompanyConnection $row): int
    {
        if ($row->driver === XCompanyConnection::DRIVER_SQLITE) {
            return (int) $connection->selectOne("SELECT COUNT(*) AS c FROM sqlite_master WHERE type = 'table'")->c;
        }

        $result = $connection->selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = ?',
            [$row->database],
        );

        return (int) $result->c;
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required when saving a database connection.');
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(
        int $companyId,
        int $actorId,
        string $area,
        string $action,
        ?array $before,
        array $after,
        string $reason,
        ?string $ip,
    ): void {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => $area,
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
