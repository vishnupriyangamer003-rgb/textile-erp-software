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
use App\Http\Requests\Masters\CustomerRequest;
use App\Models\Customer;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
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
        $customers = Customer::query()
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

        return view('masters.customers.index', compact('customers'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('masters.customers.create');
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        Customer::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('masters.customers.index')
            ->with('success', 'Customer created.');
    }

    public function edit(Customer $customer): View|RedirectResponse
    {
        $this->denyUnlessInScope($customer);

        return view('masters.customers.edit', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->denyUnlessInScope($customer);

        $customer->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $customer->is_active),
        ]);

        return redirect()
            ->route('masters.customers.index')
            ->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->denyUnlessInScope($customer);

        if ($customer->hasChildren()) {
            return back()->with('error', 'This customer has sales orders — deactivate it instead of deleting.');
        }

        $customer->delete();

        return redirect()
            ->route('masters.customers.index')
            ->with('success', 'Customer deleted.');
    }

    private function denyUnlessInScope(Customer $customer): void
    {
        abort_unless($customer->company_id === $this->scope()->id(), 403, 'This customer belongs to another company.');
    }
}
