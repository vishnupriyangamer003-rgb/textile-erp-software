<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StaffSalaryRequest;
use App\Models\Staff;
use App\Models\StaffSalary;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;

/**
 * Monthly salary rows (PLAN Phase 22). One row per person per month —
 * the unique (staff_id, period_ym) key makes a double-clicked save a
 * validation error instead of a duplicate payout. `net` is derived by
 * the model (basic + allowances − deductions), never taken from input.
 */
class StaffSalaryController extends Controller
{
    public function store(StaffSalaryRequest $request, Staff $staff): RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        StaffSalary::create($request->validated() + [
            'staff_id' => $staff->id,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('staff.show', $staff)
            ->with('success', "Salary for {$staff->name} saved.");
    }

    private function denyUnlessInScope(Staff $staff): void
    {
        abort_unless($staff->company_id === app(CurrentCompany::class)->id(), 403, 'This staff member belongs to another company.');
    }
}
