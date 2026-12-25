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
use App\Models\ApprovalRequest;
use App\Support\Controls\ApprovalService;
use App\Support\Controls\ControlsException;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $status = $request->string('status')->trim()->toString();
        $term = trim((string) $request->query('q', ''));

        $approvals = $companyId === null
            ? collect()
            : ApprovalRequest::query()
                ->forCompany($companyId)
                ->with(['requester', 'decider'])
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->when($term !== '', fn ($q) => $q->where(fn ($where) => $where
                    ->where('title', 'like', '%'.$term.'%')
                    ->orWhere('summary', 'like', '%'.$term.'%')
                    ->orWhere('request_number', 'like', '%'.$term.'%')
                    ->orWhere('module', 'like', '%'.$term.'%')))
                ->latest('id')
                ->paginate(20)
                ->withQueryString();

        return view('controls.approvals.index', [
            'approvals' => $approvals,
            'status' => $status,
            'term' => $term,
        ]);
    }

    public function approve(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $approval->company_id === $companyId, 403);

        try {
            app(ApprovalService::class)->approve(
                $approval,
                $request->user(),
                $request->string('reason')->trim()->toString() ?: null,
            );
        } catch (ControlsException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Approved {$approval->request_number}.");
    }

    public function reject(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $approval->company_id === $companyId, 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            app(ApprovalService::class)->reject($approval, $request->user(), $data['reason']);
        } catch (ControlsException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Rejected {$approval->request_number}.");
    }

    public function cancel(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $approval->company_id === $companyId, 403);

        try {
            app(ApprovalService::class)->cancel($approval, $request->user());
        } catch (ControlsException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Cancelled {$approval->request_number}.");
    }
}
