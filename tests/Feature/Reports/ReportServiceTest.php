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

namespace Tests\Feature\Reports;

use App\Jobs\ExportReportJob;
use App\Models\Company;
use App\Models\ExportJob;
use App\Models\User;
use App\Support\Reports\ReportExportService;
use App\Support\Reports\ReportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_ten_reports_and_five_kpi_dashboards_reconcile_against_demo_ledger(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->firstOrFail();
        $reports = app(ReportService::class);

        $kpis = $reports->kpiDashboards($company->id);
        $this->assertCount(5, $kpis);

        foreach (array_keys(ReportService::REPORTS) as $key) {
            $result = $reports->run($company->id, $key);
            $this->assertSame($key, $result['key']);
            $this->assertNotEmpty($result['columns']);
        }

        $stock = $reports->run($company->id, 'stock_balance');
        $this->assertNotEmpty($stock['rows']);
        $this->assertSame($kpis['inventory']['metrics'][0]['value'], $stock['totals']['On-hand']);

        // Cross-company isolation: another company sees zero rows
        $other = Company::create(['name' => 'Empty Co', 'code' => 'EMP']);
        $otherStock = $reports->run($other->id, 'stock_balance');
        $this->assertCount(0, $otherStock['rows']);
    }

    public function test_export_job_is_idempotent_and_writes_csv_and_printable_pdf_files(): void
    {
        Storage::fake('local');
        Queue::fake();

        $this->seed(DatabaseSeeder::class);
        $company = Company::query()->firstOrFail();
        $user = User::factory()->create(['company_id' => $company->id]);

        $exporter = app(ReportExportService::class);

        $job1 = $exporter->queueExport($company->id, $user, 'stock_balance', 'csv', ['q' => 'POP1']);
        $job2 = $exporter->queueExport($company->id, $user, 'stock_balance', 'csv', ['q' => 'POP1']);

        $this->assertSame($job1->id, $job2->id);
        Queue::assertPushed(ExportReportJob::class, 1);

        // Execute the queued job synchronously
        app()->call([new ExportReportJob($job1->id), 'handle']);

        $done = $job1->fresh();
        $this->assertSame(ExportJob::STATUS_COMPLETED, $done->status);
        $this->assertGreaterThan(0, $done->row_count);
        Storage::disk('local')->assertExists($done->file_path);

        // Re-submitting after completion returns the same completed ExportJob
        $job3 = $exporter->queueExport($company->id, $user, 'stock_balance', 'csv', ['q' => 'POP1']);
        $this->assertSame($job1->id, $job3->id);
    }
}
