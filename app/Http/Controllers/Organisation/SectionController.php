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
use App\Http\Requests\Organisation\SectionRequest;
use App\Models\Department;
use App\Models\Section;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SectionController extends Controller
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
        $sections = Section::query()
            ->forCompany($this->scope()->id())
            ->with('department:id,name,code')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('organisation.sections.index', compact('sections'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('organisation.sections.create', [
            'departments' => $this->departmentOptions(),
        ]);
    }

    public function store(SectionRequest $request): RedirectResponse
    {
        Section::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('organisation.sections.index')
            ->with('success', 'Section created.');
    }

    public function edit(Section $section): View|RedirectResponse
    {
        $this->denyUnlessInScope($section);

        return view('organisation.sections.edit', [
            'section' => $section,
            'departments' => $this->departmentOptions(),
        ]);
    }

    public function update(SectionRequest $request, Section $section): RedirectResponse
    {
        $this->denyUnlessInScope($section);

        $section->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $section->is_active),
        ]);

        return redirect()
            ->route('organisation.sections.index')
            ->with('success', 'Section updated.');
    }

    public function destroy(Section $section): RedirectResponse
    {
        $this->denyUnlessInScope($section);
        $section->delete();

        return redirect()
            ->route('organisation.sections.index')
            ->with('success', 'Section deleted.');
    }

    /** @return array<int, string>  departmentId => label, scoped to the current company */
    private function departmentOptions(): array
    {
        return Department::query()
            ->forCompany($this->scope()->id())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function denyUnlessInScope(Section $section): void
    {
        abort_unless($section->company_id === $this->scope()->id(), 403, 'This section belongs to another company.');
    }
}
