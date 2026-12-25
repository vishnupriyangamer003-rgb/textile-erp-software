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

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Super-Admin 3-month activity diary (PLAN Phase 21.2).
 *
 * Behind the `superadmin` route group (auth + EnsureSuperAdmin): one read-only
 * screen that merges both audit trails, plus a CSV of exactly the rows the
 * active filters select.
 */
class ActivityController extends Controller
{
    public function __construct(
        private readonly SuperAdminActivityService $service,
    ) {}

    public function index(Request $request): View|StreamedResponse
    {
        $filters = $request->only(['q', 'user_id', 'company_id', 'action', 'area', 'date_from', 'date_to']);

        if ($request->query('export') === 'csv') {
            return $this->csv($this->service->export($filters));
        }

        $data = $this->service->search($filters);

        return view('superadmin.activity', [
            'rows' => $data['rows'],
            'filters' => $data['filters'],
            'actions' => $data['actions'],
            'areas' => $data['areas'],
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * @param  list<object>  $rows
     */
    private function csv(array $rows): StreamedResponse
    {
        $fileName = 'superadmin-activity-'.now()->format('Ymd-His').'.csv';

        return Response::streamDownload(function () use ($rows): void {
            $handle = fopen('php://temp', 'r+');

            fputcsv($handle, ['When', 'Source', 'Who', 'Company', 'Action', 'Area', 'Summary', 'IP']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    (string) $row->occurred_at,
                    $row->source === 'control' ? 'Platform decision' : 'Business change',
                    (string) ($row->actor_name ?? 'System'),
                    (string) ($row->company_name ?? '—'),
                    (string) $row->action,
                    $this->areaLabel((string) $row->area),
                    (string) $row->summary,
                    (string) ($row->ip_address ?? '—'),
                ]);
            }

            rewind($handle);
            fpassthru($handle);
            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function areaLabel(string $area): string
    {
        return str_contains($area, '\\') ? substr($area, strrpos($area, '\\') + 1) : $area;
    }
}
