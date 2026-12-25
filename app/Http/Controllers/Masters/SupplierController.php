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

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\SupplierRequest;
use App\Models\Supplier;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    /**
     * Active company for THIS request — resolved lazily because Laravel
     * caches controller instances on the matched route (see PLAN change log).
     */
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $suppliers = Supplier::query()
            ->forCompany($this->scope()->id())
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('contact_person', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('masters.suppliers.index', compact('suppliers'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('masters.suppliers.create');
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('masters.suppliers.index')
            ->with('success', 'Supplier created.');
    }

    public function edit(Supplier $supplier): View|RedirectResponse
    {
        $this->denyUnlessInScope($supplier);

        return view('masters.suppliers.edit', compact('supplier'));
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $this->denyUnlessInScope($supplier);

        $supplier->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $supplier->is_active),
        ]);

        return redirect()
            ->route('masters.suppliers.index')
            ->with('success', 'Supplier updated.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $this->denyUnlessInScope($supplier);

        if ($supplier->hasChildren()) {
            return back()->with('error', 'This supplier has purchase orders — deactivate it instead of deleting.');
        }

        $supplier->delete();

        return redirect()
            ->route('masters.suppliers.index')
            ->with('success', 'Supplier deleted.');
    }

    private function denyUnlessInScope(Supplier $supplier): void
    {
        abort_unless($supplier->company_id === $this->scope()->id(), 403, 'This supplier belongs to another company.');
    }
}
