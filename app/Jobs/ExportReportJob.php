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

namespace App\Jobs;

use App\Models\ExportJob;
use App\Support\Controls\NotificationService;
use App\Support\Reports\ReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExportReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly int $exportJobId) {}

    public function handle(ReportService $reports, NotificationService $notifications): void
    {
        $job = ExportJob::query()->find($this->exportJobId);

        if ($job === null || $job->status === ExportJob::STATUS_COMPLETED) {
            return;
        }

        $job->forceFill(['status' => ExportJob::STATUS_PROCESSING])->save();

        try {
            $report = $reports->run((int) $job->company_id, $job->report_key, $job->filters ?? []);
            $ext = $job->format === 'pdf' ? 'html' : 'csv';
            $fileName = "{$job->report_key}-".now()->format('YmdHis').".{$ext}";
            $path = "exports/{$job->company_id}/{$job->id}-{$fileName}";

            $content = $job->format === 'pdf'
                ? $this->renderPrintableHtml($report)
                : $this->renderCsv($report);

            Storage::disk($job->disk)->put($path, $content);

            $job->forceFill([
                'status' => ExportJob::STATUS_COMPLETED,
                'file_path' => $path,
                'file_name' => $fileName,
                'row_count' => count($report['rows']),
                'error_message' => null,
                'completed_at' => now(),
            ])->save();

            $notifications->notify(
                (int) $job->company_id,
                (int) $job->user_id,
                'export_ready',
                "Export ready: {$report['title']}",
                "{$fileName} ({$job->row_count} row(s)) is ready to download.",
                null,
                ['export_job_id' => $job->id],
            );
        } catch (Throwable $exception) {
            $job->forceFill([
                'status' => ExportJob::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }

    /**
     * @param  array{title: string, description: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}  $report
     */
    private function renderCsv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $report['columns']);
        foreach ($report['rows'] as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param  array{title: string, description: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}  $report
     */
    private function renderPrintableHtml(array $report): string
    {
        $title = e($report['title']);
        $desc = e($report['description']);
        $ths = implode('', array_map(fn (string $c) => '<th>'.e($c).'</th>', $report['columns']));
        $trs = implode('', array_map(
            fn (array $row) => '<tr>'.implode('', array_map(fn (string $v) => '<td>'.e($v).'</td>', $row)).'</tr>',
            $report['rows'],
        ));

        return "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>{$title}</title>"
            .'<style>body{font-family:sans-serif;padding:24px;}table{width:100%;border-collapse:collapse;margin-top:16px;}th,td{border:1px solid #ddd;padding:6px 8px;text-align:left;font-size:12px;}th{background:#f5f5f5;}</style>'
            ."</head><body><h1>{$title}</h1><p>{$desc}</p><table><thead><tr>{$ths}</tr></thead><tbody>{$trs}</tbody></table></body></html>";
    }
}
