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
use App\Http\Requests\Organisation\CompanyRequest;
use App\Models\Company;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyController extends Controller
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
        $companies = Company::query()
            ->withCount(['branches', 'departments', 'sections'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('organisation.companies.index', [
            'companies' => $companies,
            'currentCompanyId' => $this->scope()->id(),
        ]);
    }

    public function create(): View
    {
        return view('organisation.companies.create');
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        Company::create($request->validated() + ['is_active' => $request->boolean('is_active', true)]);

        return redirect()
            ->route('organisation.companies.index')
            ->with('success', 'Company created.');
    }

    public function edit(Company $company): View
    {
        return view('organisation.companies.edit', ['company' => $company]);
    }

    public function update(CompanyRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated() + ['is_active' => $request->boolean('is_active', $company->is_active)]);

        return redirect()
            ->route('organisation.companies.index')
            ->with('success', 'Company updated.');
    }

    public function destroy(Company $company): RedirectResponse
    {
        if ($company->hasChildren()) {
            return back()->with('error', 'Cannot delete "'.$company->name.'" — it still has branches, departments or sections. Deactivate it instead.');
        }

        $company->delete();

        if ($this->scope()->id() === $company->id) {
            session()->forget('current_company_id');
        }

        return redirect()
            ->route('organisation.companies.index')
            ->with('success', 'Company deleted.');
    }

    /** Switch the active company scope (POST organisation/switch-company). */
    public function switchCompany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
        ]);

        $company = Company::query()->find($data['company_id']);

        if (! $company->is_active) {
            return back()->with('error', 'That company is inactive.');
        }

        $request->session()->put('current_company_id', $company->id);

        return back()->with('success', 'Now working in '.$company->name.'.');
    }
}
