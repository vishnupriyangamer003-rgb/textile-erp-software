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
use App\Http\Requests\Masters\ProductTypeRequest;
use App\Models\ProductType;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductTypeController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $productTypes = ProductType::query()
            ->forCompany($this->scope()->id())
            ->withCount(['categories', 'products'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('masters.product_types.index', compact('productTypes'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — product types belong to a company.');
        }

        return view('masters.product_types.create');
    }

    public function store(ProductTypeRequest $request): RedirectResponse
    {
        $productType = ProductType::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('masters.product-types.index')
            ->with('success', 'Product type "'.$productType->name.'" created.');
    }

    public function edit(ProductType $productType): View|RedirectResponse
    {
        $this->denyUnlessInScope($productType);

        return view('masters.product_types.edit', compact('productType'));
    }

    public function update(ProductTypeRequest $request, ProductType $productType): RedirectResponse
    {
        $this->denyUnlessInScope($productType);

        $productType->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $productType->is_active),
        ]);

        return redirect()->route('masters.product-types.index')
            ->with('success', 'Product type updated.');
    }

    public function destroy(ProductType $productType): RedirectResponse
    {
        $this->denyUnlessInScope($productType);

        if ($productType->hasChildren()) {
            return back()->with('error', 'This product type still has categories or products — deactivate it instead.');
        }

        $productType->delete();

        return redirect()->route('masters.product-types.index')
            ->with('success', 'Product type deleted.');
    }

    private function denyUnlessInScope(ProductType $productType): void
    {
        abort_unless($productType->company_id === $this->scope()->id(), 403, 'This product type belongs to another company.');
    }
}
