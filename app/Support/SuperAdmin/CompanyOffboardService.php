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
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 30.4 — Offboarding JSON bundle exporter.
 *
 * Exports the company's own row and every company-scoped table's rows into a
 * manifest-backed JSON bundle while stripping all credential/token columns and
 * skipping secret/session tables. Nothing is deleted.
 */
class CompanyOffboardService
{
    public const CONTROL_AREA = 'offboarding';

    /** @var array<int, string> */
    private const EXCLUDED_TABLES = [
        'sessions',
        'password_reset_tokens',
        'x_company_connections',
    ];

    /** @var array<int, string> */
    private const SECRET_COLUMNS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @return array{manifest: array<string, mixed>, tables: array<string, array<int, array<string, mixed>>>}
     */
    public function export(Company $company, User $actor, ?string $ip = null): array
    {
        $tables = [];
        $rowCounts = [];

        $companyRow = DB::table('companies')->where('id', $company->id)->first();
        if ($companyRow !== null) {
            $tables['companies'] = [$this->stripSecrets((array) $companyRow)];
            $rowCounts['companies'] = 1;
        }

        $tableNames = Schema::getTableListing();
        sort($tableNames);

        foreach ($tableNames as $table) {
            // Strip schema prefix if Schema::getTableListing returns `db.table` on MySQL.
            $short = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

            if ($short === 'companies' || in_array($short, self::EXCLUDED_TABLES, true)) {
                continue;
            }

            if (! Schema::hasColumn($short, 'company_id')) {
                continue;
            }

            $rows = DB::table($short)
                ->where('company_id', $company->id)
                ->get()
                ->map(fn ($row): array => $this->stripSecrets((array) $row))
                ->values()
                ->all();

            $tables[$short] = $rows;
            $rowCounts[$short] = count($rows);
        }

        $totalRows = array_sum($rowCounts);

        $manifest = [
            'company_id' => $company->id,
            'company_code' => $company->code,
            'company_name' => $company->name,
            'generated_at' => now()->toIso8601String(),
            'app_version' => (string) config('app.version', '1.0'),
            'table_count' => count($rowCounts),
            'total_rows' => $totalRows,
            'row_counts' => $rowCounts,
        ];

        XControlAudit::query()->create([
            'company_id' => $company->id,
            'actor_id' => $actor->id,
            'control_area' => self::CONTROL_AREA,
            'action' => 'exported',
            'before_state' => null,
            'after_state' => [
                'table_count' => count($rowCounts),
                'total_rows' => $totalRows,
            ],
            'reason' => 'Company offboarding JSON bundle exported',
            'ip_address' => $ip,
            'created_at' => now(),
        ]);

        return [
            'manifest' => $manifest,
            'tables' => $tables,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function stripSecrets(array $row): array
    {
        foreach (self::SECRET_COLUMNS as $col) {
            unset($row[$col]);
        }

        return $row;
    }
}
