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
use App\Http\Requests\Masters\ProductAttributeRequest;
use App\Models\AttributeOption;
use App\Models\BomItemFormulaMapping;
use App\Models\FormulaVariable;
use App\Models\ProductAttribute;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductAttributeController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $attributes = ProductAttribute::query()
            ->forCompany($this->scope()->id())
            ->withCount(['options', 'productAttributeValues'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('masters.attributes.index', compact('attributes'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — attributes belong to a company.');
        }

        return view('masters.attributes.create', [
            'optionsText' => '',
            'hasValues' => false,
        ]);
    }

    public function store(ProductAttributeRequest $request): RedirectResponse
    {
        $attribute = DB::transaction(function () use ($request): ProductAttribute {
            $attribute = ProductAttribute::create($request->validated() + [
                'company_id' => $this->scope()->id(),
                'is_variant' => $request->boolean('is_variant'),
                'is_required' => $request->boolean('is_required'),
                'is_filterable' => $request->boolean('is_filterable'),
                'is_active' => $request->boolean('is_active', true),
            ]);

            $this->syncOptions($attribute, $attribute->usesOptions() ? $request->parsedOptions() : []);

            return $attribute;
        });

        return redirect()->route('masters.attributes.index')
            ->with('success', 'Attribute "'.$attribute->name.'" created.');
    }

    public function edit(ProductAttribute $attribute): View|RedirectResponse
    {
        $this->denyUnlessInScope($attribute);

        $attribute->load('options')->loadCount('productAttributeValues');

        $optionsText = $attribute->options
            ->map(fn (AttributeOption $option): string => $option->code ? "{$option->value} | {$option->code}" : $option->value)
            ->implode("\n");

        return view('masters.attributes.edit', [
            'attribute' => $attribute,
            'optionsText' => $optionsText,
            'hasValues' => $attribute->product_attribute_values_count > 0,
        ]);
    }

    public function update(ProductAttributeRequest $request, ProductAttribute $attribute): RedirectResponse
    {
        $this->denyUnlessInScope($attribute);

        DB::transaction(function () use ($request, $attribute): void {
            $attribute->update($request->validated() + [
                'is_variant' => $request->boolean('is_variant'),
                'is_required' => $request->boolean('is_required'),
                'is_filterable' => $request->boolean('is_filterable'),
                'is_active' => $request->boolean('is_active', $attribute->is_active),
            ]);

            $this->syncOptions($attribute, $attribute->usesOptions() ? $request->parsedOptions() : []);
        });

        return redirect()->route('masters.attributes.index')
            ->with('success', 'Attribute updated.');
    }

    public function destroy(ProductAttribute $attribute): RedirectResponse
    {
        $this->denyUnlessInScope($attribute);

        if ($attribute->productAttributeValues()->exists()) {
            return back()->with('error', 'Products already store a value for this attribute — deactivate it instead.');
        }

        if (FormulaVariable::where('source_attribute_id', $attribute->id)->count() > 0
            || BomItemFormulaMapping::where('source_attribute_id', $attribute->id)->count() > 0) {
            return back()->with('error', 'This attribute is referenced by formula variables or BOM mappings — deactivate it instead.');
        }

        // Options cascade with the attribute. Existing variant combinations keep
        // the old value in their JSON until the next variant sync deactivates them.
        $attribute->delete();

        return redirect()->route('masters.attributes.index')
            ->with('success', 'Attribute deleted.');
    }

    /**
     * Make the stored option list match the submitted one.
     *
     * @param  array<int, array{value: string, code: string|null}>  $options
     */
    private function syncOptions(ProductAttribute $attribute, array $options): void
    {
        $kept = [];

        foreach (array_values($options) as $sortOrder => $entry) {
            $option = $attribute->options()->updateOrCreate(
                ['value' => $entry['value']],
                [
                    'code' => $entry['code'],
                    'sort_order' => $sortOrder,
                ],
            );

            $kept[] = $option->id;
        }

        // Query the model, not the relation: `options()` carries an ORDER BY and
        // sqlite rejects DELETE … ORDER BY.
        AttributeOption::query()
            ->where('product_attribute_id', $attribute->id)
            ->when($kept !== [], fn ($query) => $query->whereNotIn('id', $kept))
            ->delete();
    }

    private function denyUnlessInScope(ProductAttribute $attribute): void
    {
        abort_unless($attribute->company_id === $this->scope()->id(), 403, 'This attribute belongs to another company.');
    }
}
