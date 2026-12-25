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
use App\Http\Requests\Organisation\BranchRequest;
use App\Models\Branch;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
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
        $branches = Branch::query()
            ->forCompany($this->scope()->id())
            ->withCount('departments')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('organisation.branches.index', compact('branches'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — branches belong to a company.');
        }

        return view('organisation.branches.create');
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();

        try {
            app(SuperAdminControlResolver::class)->assertWithinQuota(
                $companyId,
                'max_branches',
                Branch::forCompany($companyId)->count(),
                'branch',
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $branch = Branch::create($request->validated() + [
            'company_id' => $companyId,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('organisation.branches.index')
            ->with('success', 'Branch "'.$branch->name.'" created.');
    }

    public function edit(Branch $branch): View|RedirectResponse
    {
        $this->denyUnlessInScope($branch);

        return view('organisation.branches.edit', compact('branch'));
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $this->denyUnlessInScope($branch);

        $branch->update($request->validated() + ['is_active' => $request->boolean('is_active', $branch->is_active)]);

        return redirect()
            ->route('organisation.branches.index')
            ->with('success', 'Branch updated.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        $this->denyUnlessInScope($branch);

        if ($branch->hasChildren()) {
            return back()->with('error', 'Cannot delete "'.$branch->name.'" — it still has departments. Deactivate it instead.');
        }

        $branch->delete();

        return redirect()
            ->route('organisation.branches.index')
            ->with('success', 'Branch deleted.');
    }

    /** A record belonging to another company must not leak through a stale URL. */
    private function denyUnlessInScope(Branch $branch): void
    {
        abort_unless($branch->company_id === $this->scope()->id(), 403, 'This branch belongs to another company.');
    }
}
