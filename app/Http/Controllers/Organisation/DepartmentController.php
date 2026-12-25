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

namespace App\Http\Controllers\Organisation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organisation\DepartmentRequest;
use App\Models\Branch;
use App\Models\Department;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    /**
     * The active company for THIS request.
     *
     * Resolved lazily: Laravel caches controller instances on the matched route
     * object, so a constructor-injected value could go stale across requests.
     */
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $departments = Department::query()
            ->forCompany($this->scope()->id())
            ->with('branch:id,name,code')
            ->withCount('sections')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('organisation.departments.index', compact('departments'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('organisation.departments.create', [
            'branches' => $this->branchOptions(),
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        Department::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('organisation.departments.index')
            ->with('success', 'Department created.');
    }

    public function edit(Department $department): View|RedirectResponse
    {
        $this->denyUnlessInScope($department);

        return view('organisation.departments.edit', [
            'department' => $department,
            'branches' => $this->branchOptions(),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $this->denyUnlessInScope($department);

        $department->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $department->is_active),
        ]);

        return redirect()
            ->route('organisation.departments.index')
            ->with('success', 'Department updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        $this->denyUnlessInScope($department);

        if ($department->hasChildren()) {
            return back()->with('error', 'Cannot delete "'.$department->name.'" — it still has sections. Deactivate it instead.');
        }

        $department->delete();

        return redirect()
            ->route('organisation.departments.index')
            ->with('success', 'Department deleted.');
    }

    /** @return array<int, string>  branchId => label, scoped to the current company */
    private function branchOptions(): array
    {
        return Branch::query()
            ->forCompany($this->scope()->id())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function denyUnlessInScope(Department $department): void
    {
        abort_unless($department->company_id === $this->scope()->id(), 403, 'This department belongs to another company.');
    }
}
