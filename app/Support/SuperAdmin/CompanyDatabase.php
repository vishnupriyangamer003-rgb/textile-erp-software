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

use App\Models\SuperAdmin\XCompanyConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Resolves the database a company's data lives in (PLAN Phase 20.1).
 *
 * `CompanyDatabase::for()` is the seam every future per-company query goes
 * through: it returns the company's own registered connection when a row is
 * saved AND switched on, otherwise the default connection (`.env`'s
 * `textile_erp`, or the `:memory:` sqlite under phpunit). A company with no
 * row, an inactive row or a broken row therefore keeps working exactly as it
 * does today — the fallback is total.
 *
 * Nothing in here ever creates, alters or drops a database: the stored
 * credentials are only ever used to *open* a connection.
 */
class CompanyDatabase
{
    /** Connection names are always `{prefix}{companyId}` — never a built-in name. */
    public const CONNECTION_PREFIX = 'company_';

    /**
     * Connection name for a company: its own when active, the default otherwise.
     */
    public static function for(?int $companyId): string
    {
        $default = (string) config('database.default');

        if ($companyId === null || $companyId <= 0) {
            return $default;
        }

        if (! Schema::connection(config('superadmin.connection'))->hasTable('x_company_connections')) {
            return $default;
        }

        $row = XCompanyConnection::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($row === null) {
            return $default;
        }

        return self::register($row);
    }

    /**
     * Drop the runtime registration for a company (deactivated or renamed
     * credentials) so nothing can keep opening the old connection.
     */
    public static function release(?int $companyId): void
    {
        if ($companyId === null || $companyId <= 0) {
            return;
        }

        self::forget(self::CONNECTION_PREFIX.$companyId);
    }

    /**
     * Remove a runtime connection entry: any pooled PDO first, then the config
     * key itself (the config repository has no forget(), so the array is
     * rewritten without the entry).
     */
    public static function forget(string $name): void
    {
        DB::purge($name);

        $connections = (array) config('database.connections', []);
        unset($connections[$name]);
        config(['database.connections' => $connections]);
    }

    /**
     * Register a row under its connection name and return that name.
     *
     * @throws SuperAdminException when the name is not the derived `company_{id}`
     */
    public static function register(XCompanyConnection $row): string
    {
        $name = (string) $row->connection_name;

        if ($name !== self::CONNECTION_PREFIX.$row->company_id) {
            throw new SuperAdminException(
                "Refusing to register unexpected connection name [{$name}] — expected [".self::CONNECTION_PREFIX.$row->company_id.'].',
            );
        }

        config(['database.connections.'.$name => self::configArray($row)]);

        // Drop any pooled PDO so a changed host or password takes effect at once.
        DB::purge($name);

        return $name;
    }

    /**
     * Laravel `database.connections.*` entry built from a stored row.
     *
     * @return array<string, mixed>
     */
    public static function configArray(XCompanyConnection $row): array
    {
        $config = [
            'driver' => (string) $row->driver,
            'database' => (string) $row->database,
            'prefix' => '',
            'prefix_indexes' => true,
        ];

        if ($row->driver === XCompanyConnection::DRIVER_SQLITE) {
            return $config + ['foreign_key_constraints' => true];
        }

        return $config + [
            'host' => (string) $row->host,
            'port' => (int) $row->port,
            'username' => (string) $row->username,
            // The `encrypted` cast hands back the decrypted secret here.
            'password' => $row->password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'strict' => true,
            'engine' => null,
            // A dead host must never hang a Super-Admin click.
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ];
    }
}
