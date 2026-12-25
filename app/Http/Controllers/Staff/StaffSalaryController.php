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
use App\Http\Requests\Staff\StaffSalaryRequest;
use App\Models\Staff;
use App\Models\StaffSalary;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Monthly salary register & per-employee salary rows (PLAN Phase 22 + Payroll Extension).
 * One row per person per month — the unique (staff_id, period_ym) key makes a
 * double-clicked save a validation error instead of a duplicate payout. `net` is
 * derived by the model (basic + allowances − deductions), never taken from input.
 */
class StaffSalaryController extends Controller
{
    public function index(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $period = (string) $request->string('period_ym', now()->format('Y-m'))->trim();
        if (! preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = now()->format('Y-m');
        }

        $status = (string) $request->string('status', 'all')->trim();
        if (! in_array($status, ['all', 'paid', 'unpaid'], true)) {
            $status = 'all';
        }

        $term = trim((string) $request->string('q'));

        $baseQuery = StaffSalary::query()
            ->with(['staff', 'creator'])
            ->where('period_ym', $period)
            ->whereHas('staff', function ($query) use ($companyId, $term): void {
                $query->where('company_id', $companyId);
                if ($term !== '') {
                    $query->where(function ($q) use ($term): void {
                        $q->where('name', 'like', "%{$term}%")
                            ->orWhere('code', 'like', "%{$term}%")
                            ->orWhere('designation', 'like', "%{$term}%");
                    });
                }
            });

        // Summary KPIs across the whole company for the selected period.
        $allForPeriod = StaffSalary::query()
            ->where('period_ym', $period)
            ->whereHas('staff', fn ($q) => $q->where('company_id', $companyId))
            ->get(['basic', 'allowances', 'deductions', 'net', 'paid_on']);

        $summary = [
            'count' => $allForPeriod->count(),
            'paid_count' => $allForPeriod->whereNotNull('paid_on')->count(),
            'unpaid_count' => $allForPeriod->whereNull('paid_on')->count(),
            'total_basic' => (float) $allForPeriod->sum('basic'),
            'total_allowances' => (float) $allForPeriod->sum('allowances'),
            'total_deductions' => (float) $allForPeriod->sum('deductions'),
            'total_net' => (float) $allForPeriod->sum('net'),
        ];

        if ($status === 'paid') {
            $baseQuery->whereNotNull('paid_on');
        } elseif ($status === 'unpaid') {
            $baseQuery->whereNull('paid_on');
        }

        $salaries = $baseQuery
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $pendingStaff = Staff::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereDoesntHave('salaries', fn ($q) => $q->where('period_ym', $period))
            ->orderBy('name')
            ->get();

        $eligibleForGenerate = $pendingStaff->filter(fn (Staff $s) => (float) ($s->default_basic ?? 0) > 0)->count();

        return view('staff.salaries.index', compact(
            'salaries',
            'period',
            'status',
            'term',
            'summary',
            'pendingStaff',
            'eligibleForGenerate',
        ));
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'period_ym' => ['required', 'date_format:Y-m'],
        ], [], ['period_ym' => 'payroll period']);

        $companyId = app(CurrentCompany::class)->id();
        $period = $validated['period_ym'];
        $actorId = $request->user()?->id;

        $created = DB::transaction(function () use ($companyId, $period, $actorId): int {
            $candidates = Staff::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->whereNotNull('default_basic')
                ->where('default_basic', '>', 0)
                ->whereDoesntHave('salaries', fn ($q) => $q->where('period_ym', $period))
                ->get();

            $count = 0;
            foreach ($candidates as $member) {
                StaffSalary::create([
                    'staff_id' => $member->id,
                    'period_ym' => $period,
                    'basic' => $member->default_basic,
                    'allowances' => $member->default_allowances ?? 0,
                    'deductions' => 0,
                    'created_by' => $actorId,
                ]);
                $count++;
            }

            return $count;
        });

        if ($created === 0) {
            return redirect()
                ->route('staff.salaries.index', ['period_ym' => $period])
                ->with('info', "No new payroll rows generated for {$period} (all active staff with default basic salary already have a row).");
        }

        return redirect()
            ->route('staff.salaries.index', ['period_ym' => $period])
            ->with('success', "Generated {$created} salary row(s) for {$period}.");
    }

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

    public function update(StaffSalaryRequest $request, Staff $staff, StaffSalary $salary): RedirectResponse
    {
        $this->denyUnlessSalaryOwned($staff, $salary);

        $salary->fill($request->validated());
        $salary->save();

        return back()->with('success', "Salary for {$staff->name} ({$salary->period_ym}) updated.");
    }

    public function markPaid(Request $request, Staff $staff, StaffSalary $salary): RedirectResponse
    {
        $this->denyUnlessSalaryOwned($staff, $salary);

        $validated = $request->validate([
            'paid_on' => ['nullable', 'date'],
        ]);

        $salary->paid_on = $validated['paid_on'] ?? now()->toDateString();
        $salary->save();

        return back()->with('success', "Marked {$staff->name} ({$salary->period_ym}) as paid.");
    }

    public function destroy(Staff $staff, StaffSalary $salary): RedirectResponse
    {
        $this->denyUnlessSalaryOwned($staff, $salary);

        if ($salary->paid_on !== null) {
            return back()->with('error', 'Paid salary rows cannot be deleted — clear the paid date first if it was recorded by mistake.');
        }

        $period = $salary->period_ym;
        $salary->delete();

        return back()->with('success', "Removed {$period} salary row for {$staff->name}.");
    }

    public function payslip(Staff $staff, StaffSalary $salary): View
    {
        $this->denyUnlessSalaryOwned($staff, $salary);
        $staff->load('company');
        $salary->load('creator');

        return view('staff.salaries.payslip', compact('staff', 'salary'));
    }

    private function denyUnlessInScope(Staff $staff): void
    {
        abort_unless($staff->company_id === app(CurrentCompany::class)->id(), 403, 'This staff member belongs to another company.');
    }

    private function denyUnlessSalaryOwned(Staff $staff, StaffSalary $salary): void
    {
        $this->denyUnlessInScope($staff);
        abort_unless($salary->staff_id === $staff->id, 404);
    }
}
