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

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SuperAdmin\XRetentionSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Exports aged audit_logs rows to JSONL archives and prunes them per company
 * retention policy (XRetentionSetting::trash_days or --days override).
 */
class ArchiveAuditLogsCommand extends Command
{
    protected $signature = 'erp:archive-audits
                            {--days= : Override retention days for all companies (default: per-company or 365)}
                            {--dry-run : Report how many rows would be archived without deleting}';

    protected $description = 'Archive and prune aged audit_logs rows to cold JSONL storage';

    public function handle(): int
    {
        $overrideDays = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;
        $dryRun = (bool) $this->option('dry-run');
        $totalArchived = 0;

        foreach (Company::query()->cursor() as $company) {
            $days = $overrideDays ?? (int) (XRetentionSetting::query()
                ->where('company_id', $company->id)
                ->value('trash_days') ?? 365);

            $cutoff = now()->subDays(max(1, $days));
            $query = AuditLog::query()
                ->where('company_id', $company->id)
                ->where('created_at', '<', $cutoff);

            $count = $query->count();
            if ($count === 0) {
                continue;
            }

            if ($dryRun) {
                $this->info("[dry-run] Company {$company->code}: {$count} row(s) older than {$days} days.");
                $totalArchived += $count;

                continue;
            }

            $path = "archives/audits/company-{$company->id}-".now()->format('Ymd_His').'.jsonl';
            $lines = [];
            foreach ($query->orderBy('id')->cursor() as $row) {
                $lines[] = json_encode($row->toArray(), JSON_UNESCAPED_SLASHES);
            }
            Storage::disk('local')->put($path, implode("\n", $lines)."\n");

            $deleted = AuditLog::query()
                ->where('company_id', $company->id)
                ->where('created_at', '<', $cutoff)
                ->delete();

            $this->info("Company {$company->code}: archived {$deleted} row(s) to {$path}.");
            $totalArchived += $deleted;
        }

        $this->info("Done. Total rows processed: {$totalArchived}.");

        return self::SUCCESS;
    }
}
