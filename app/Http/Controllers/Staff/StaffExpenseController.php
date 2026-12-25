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

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StaffExpenseRequest;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;

/**
 * Day-to-day HR expenses against a person (PLAN Phase 22) — canteen and
 * festival advances, travel, medical and similar spends.
 */
class StaffExpenseController extends Controller
{
    public function store(StaffExpenseRequest $request, Staff $staff): RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        StaffExpense::create($request->validated() + [
            'staff_id' => $staff->id,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('staff.show', $staff)
            ->with('success', "Expense recorded against {$staff->name}.");
    }

    private function denyUnlessInScope(Staff $staff): void
    {
        abort_unless($staff->company_id === app(CurrentCompany::class)->id(), 403, 'This staff member belongs to another company.');
    }
}
