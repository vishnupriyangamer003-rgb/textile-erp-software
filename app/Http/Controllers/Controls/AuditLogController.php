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

namespace App\Http\Controllers\Controls;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\CurrentCompany;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $term = $request->string('q')->trim()->toString();
        $action = $request->string('action')->trim()->toString();

        $logs = $companyId === null
            ? collect()
            : AuditLog::query()
                ->where('company_id', $companyId)
                ->with('user')
                ->when($action !== '', fn ($q) => $q->where('action', $action))
                ->when($term !== '', fn ($q) => $q->where(function ($sub) use ($term) {
                    $sub->where('auditable_type', 'like', "%{$term}%")
                        ->orWhere('action', 'like', "%{$term}%");
                }))
                ->latest('id')
                ->paginate(25)
                ->withQueryString();

        return view('controls.audit.index', [
            'logs' => $logs,
            'term' => $term,
            'action' => $action,
        ]);
    }
}
