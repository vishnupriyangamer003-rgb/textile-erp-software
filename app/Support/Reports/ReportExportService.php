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

namespace App\Support\Reports;

use App\Jobs\ExportReportJob;
use App\Models\ExportJob;
use App\Models\User;
use App\Support\SuperAdmin\UsageMeterService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReportExportService
{
    /**
     * Queue a report export idempotently: identical `(company, user, report, format, filters)`
     * returns the existing job instead of creating duplicates.
     *
     * @param  array<string, mixed>  $filters
     */
    public function queueExport(
        int $companyId,
        User $actor,
        string $reportKey,
        string $format = 'csv',
        array $filters = [],
    ): ExportJob {
        if (! isset(ReportService::REPORTS[$reportKey])) {
            throw new InvalidArgumentException("Unknown report '{$reportKey}'.");
        }

        $fmt = in_array($format, ['csv', 'pdf'], true) ? $format : 'csv';
        ksort($filters);
        $key = hash('sha256', json_encode([
            'company_id' => $companyId,
            'user_id' => $actor->id,
            'report_key' => $reportKey,
            'format' => $fmt,
            'filters' => $filters,
        ], JSON_THROW_ON_ERROR));

        $shouldDispatch = false;

        $job = DB::transaction(function () use ($companyId, $actor, $reportKey, $fmt, $filters, $key, &$shouldDispatch): ExportJob {
            $existing = ExportJob::query()
                ->where('company_id', $companyId)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->status !== ExportJob::STATUS_FAILED) {
                return $existing;
            }

            $shouldDispatch = true;

            if ($existing !== null) {
                $existing->forceFill([
                    'status' => ExportJob::STATUS_QUEUED,
                    'error_message' => null,
                ])->save();

                return $existing;
            }

            return ExportJob::create([
                'company_id' => $companyId,
                'user_id' => $actor->id,
                'report_key' => $reportKey,
                'format' => $fmt,
                'filters' => $filters === [] ? null : $filters,
                'idempotency_key' => $key,
                'status' => ExportJob::STATUS_QUEUED,
                'disk' => 'local',
            ]);
        });

        if ($shouldDispatch) {
            ExportReportJob::dispatch($job->id);

            // Phase 28.2 — advisory metering only (one per queued export).
            app(UsageMeterService::class)->increment(
                $companyId,
                UsageMeterService::METRIC_EXPORTS_MONTH,
            );
        }

        return $job->fresh();
    }
}
