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

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\ExportJob;
use App\Support\CurrentCompany;
use App\Support\Reports\ReportExportService;
use App\Support\Reports\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $reports = app(ReportService::class);
        $term = trim((string) $request->query('q', ''));

        $catalog = collect(ReportService::REPORTS)
            ->when($term !== '', fn ($items) => $items->filter(fn (array $report) => str_contains(
                strtolower($report['title'].' '.$report['group'].' '.($report['description'] ?? '')),
                strtolower($term),
            )));

        $kpis = $companyId === null ? [] : $reports->kpiDashboards($companyId);
        $exports = $companyId === null
            ? collect()
            : ExportJob::query()->forCompany($companyId)->latest('id')->limit(15)->get();

        return view('reports.index', [
            'kpis' => $kpis,
            'catalog' => $catalog,
            'term' => $term,
            'exports' => $exports,
        ]);
    }

    public function show(Request $request, string $reportKey): View
    {
        abort_unless(isset(ReportService::REPORTS[$reportKey]), 404);

        $companyId = $this->scope()->id();
        $q = $request->string('q')->trim()->toString();

        $report = $companyId === null
            ? array_merge(['key' => $reportKey], ReportService::REPORTS[$reportKey], ['columns' => [], 'rows' => [], 'totals' => []])
            : app(ReportService::class)->run($companyId, $reportKey, ['q' => $q]);

        $exports = $companyId === null
            ? collect()
            : ExportJob::query()
                ->forCompany($companyId)
                ->where('report_key', $reportKey)
                ->latest('id')
                ->limit(10)
                ->get();

        return view('reports.show', [
            'report' => $report,
            'q' => $q,
            'exports' => $exports,
        ]);
    }

    public function export(Request $request, string $reportKey): RedirectResponse
    {
        abort_unless(isset(ReportService::REPORTS[$reportKey]), 404);

        $companyId = $this->scope()->id();
        abort_unless($companyId !== null, 403);

        $data = $request->validate([
            'format' => ['required', 'string', Rule::in(['csv', 'pdf'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $filters = [];
        if (! empty($data['q'])) {
            $filters['q'] = trim($data['q']);
        }

        $job = app(ReportExportService::class)->queueExport(
            $companyId,
            $request->user(),
            $reportKey,
            $data['format'],
            $filters,
        );

        return back()->with('success', "Export job #{$job->id} ({$job->format}) is {$job->status}.");
    }

    public function download(ExportJob $exportJob): StreamedResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $exportJob->company_id === $companyId, 403);
        abort_unless($exportJob->status === ExportJob::STATUS_COMPLETED && $exportJob->file_path !== null, 404);

        $disk = Storage::disk($exportJob->disk);
        abort_unless($disk->exists($exportJob->file_path), 404);

        return $disk->download($exportJob->file_path, $exportJob->file_name ?? 'report.csv');
    }
}
