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
use App\Http\Requests\Masters\CategoryRequest;
use App\Models\Category;
use App\Models\ProductType;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();

        $categories = Category::query()
            ->forCompany($companyId)
            ->with(['productType', 'parent'])
            ->withCount(['children', 'products'])
            ->when($request->filled('product_type_id'), fn ($q) => $q->where('product_type_id', $request->integer('product_type_id')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('masters.categories.index', [
            'categories' => $categories,
            'productTypes' => $this->productTypes(),
            'categoryPaths' => Category::pathMapForCompany($companyId),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — categories belong to a company.');
        }

        $companyId = $this->scope()->id();

        return view('masters.categories.create', [
            'productTypes' => $this->productTypes(),
            'parents' => Category::query()->forCompany($companyId)->orderBy('name')->get(),
            'categoryPaths' => Category::pathMapForCompany($companyId),
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = Category::create($request->validated() + [
            'company_id' => $this->scope()->id(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('masters.categories.index')
            ->with('success', 'Category "'.$category->name.'" created.');
    }

    public function edit(Category $category): View|RedirectResponse
    {
        $this->denyUnlessInScope($category);

        $companyId = $this->scope()->id();
        $excluded = array_merge([$category->id], $category->descendantIds());

        return view('masters.categories.edit', [
            'category' => $category,
            'productTypes' => $this->productTypes(),
            'parents' => Category::query()
                ->forCompany($companyId)
                ->whereNotIn('id', $excluded)
                ->orderBy('name')
                ->get(),
            'categoryPaths' => Category::pathMapForCompany($companyId),
            'hasChildren' => $category->hasChildren(),
        ]);
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $this->denyUnlessInScope($category);

        $category->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $category->is_active),
        ]);

        return redirect()->route('masters.categories.index')
            ->with('success', 'Category updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->denyUnlessInScope($category);

        if ($category->hasChildren()) {
            return back()->with('error', 'This category still has sub-categories or products — deactivate it instead.');
        }

        $category->delete();

        return redirect()->route('masters.categories.index')
            ->with('success', 'Category deleted.');
    }

    /** @return EloquentCollection<int, ProductType> */
    private function productTypes(): EloquentCollection
    {
        return ProductType::query()
            ->forCompany($this->scope()->id())
            ->orderBy('name')
            ->get();
    }

    private function denyUnlessInScope(Category $category): void
    {
        abort_unless($category->company_id === $this->scope()->id(), 403, 'This category belongs to another company.');
    }
}
