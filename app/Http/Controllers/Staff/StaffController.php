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
use App\Http\Requests\Staff\StaffRequest;
use App\Models\Staff;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff master — the people who work at the mill (PLAN Phase 22).
 *
 * Company-scoped like every master: a tenant only ever sees and edits its
 * own people. Delete is really "deactivate when history exists": a person
 * with salary or expense rows keeps them forever, so the row is switched
 * off instead of dropped (the FKs RESTRICT as a backstop).
 */
class StaffController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $term = $request->string('q')->toString();

        // Company-split (PLAN 22.3): only a Super-Admin may widen the list to
        // every company; a company user's ?scope=all is silently ignored.
        $isSuperAdmin = (bool) $request->user()?->hasRole('super-admin');
        $scope = $isSuperAdmin && $request->query('scope') === 'all' ? 'all' : 'company';

        $staff = Staff::query()
            ->when($scope === 'company', fn ($query) => $query->forCompany($this->scope()->id()))
            ->with(['user', 'company'])
            ->withCount(['salaries', 'expenses'])
            ->when($term !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')
                ->orWhere('designation', 'like', '%'.$term.'%')
                ->orWhere('phone', 'like', '%'.$term.'%')))
            ->when($scope === 'all', fn ($query) => $query->orderBy('company_id'))
            ->orderBy('code')
            ->get();

        return view('staff.index', compact('staff', 'term', 'scope', 'isSuperAdmin'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — staff belong to a company.');
        }

        return view('staff.create', ['userOptions' => $this->userOptions()]);
    }

    public function store(StaffRequest $request): RedirectResponse
    {
        $staff = Staff::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('staff.index')
            ->with('success', "{$staff->name} added to the staff list.");
    }

    /**
     * Staff Detail page (PLAN 22.3): profile, optional role assignment for
     * the linked login, salary history + entry form, expense table + form.
     */
    public function show(Staff $staff): View
    {
        $this->denyUnlessInScope($staff);

        $staff->load([
            'salaries' => fn ($query) => $query->orderByDesc('period_ym'),
            'expenses' => fn ($query) => $query->orderByDesc('spent_on')->orderByDesc('id'),
            'user.roles',
            'company',
        ]);

        return view('staff.show', [
            'staff' => $staff,
            'currentRole' => $staff->user?->roles->first()?->name,
            'roleOptions' => [
                'viewer' => 'Viewer — read only',
                'operator' => 'Operator — view, create, update',
                'manager' => 'Manager — day-to-day management, incl. delete staff',
                'admin' => 'Admin — full company access',
            ],
            'expenseCategories' => ['canteen', 'advance', 'travel', 'medical', 'festival', 'other'],
        ]);
    }

    /**
     * Assign THE role for the linked login (PLAN 22.3). Super-Admin is
     * deliberately absent from the list — only the platform administrator
     * on /superadmin may ever grant it.
     */
    public function assignRole(Request $request, Staff $staff): RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        if ($staff->user_id === null || $staff->user === null) {
            return back()->with('error', "{$staff->name} has no software login linked — link one via Edit first, then assign a role.");
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(['viewer', 'operator', 'manager', 'admin'])],
        ], [
            'role.in' => 'Choose viewer, operator, manager or admin. Super-Admin is granted only by the platform administrator.',
        ]);

        $staff->user->syncRoles([$validated['role']]);

        return back()->with('success', "{$staff->user->name} is now {$validated['role']}.");
    }

    public function edit(Staff $staff): View|RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        return view('staff.edit', [
            'staff' => $staff,
            'userOptions' => $this->userOptions(),
        ]);
    }

    public function update(StaffRequest $request, Staff $staff): RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        $staff->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $staff->is_active),
        ]);

        return redirect()
            ->route('staff.index')
            ->with('success', "{$staff->name} updated.");
    }

    /**
     * A person with pay or expense history is never dropped — the rows that
     * reference them must stay readable forever. Deactivate instead (same
     * rule as the other masters).
     */
    public function destroy(Staff $staff): RedirectResponse
    {
        $this->denyUnlessInScope($staff);

        $salaries = $staff->salaries()->count();
        $expenses = $staff->expenses()->count();

        if ($salaries > 0 || $expenses > 0) {
            $staff->update(['is_active' => false]);

            return back()->with('success', "{$staff->name} has salary/expense history ({$salaries} salary row(s), {$expenses} expense row(s)) — deactivated instead of deleted so the history stays intact.");
        }

        $staff->delete();

        return redirect()
            ->route('staff.index')
            ->with('success', "{$staff->name} deleted.");
    }

    /** Logins of this company that can be linked to a staff record. */
    private function userOptions(): array
    {
        $companyId = $this->scope()->id();

        if ($companyId === null) {
            return [];
        }

        return User::query()
            ->where('company_id', $companyId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function denyUnlessInScope(Staff $staff): void
    {
        abort_unless($staff->company_id === $this->scope()->id(), 403, 'This staff member belongs to another company.');
    }
}
