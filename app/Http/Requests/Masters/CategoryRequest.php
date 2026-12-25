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

namespace App\Http\Requests\Masters;

use App\Models\Category;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Category master (PLAN Phase 2 task 2.6).
 *
 * Categories form a tree inside one product type: `parent_id` must point at a
 * category of the SAME company and SAME product type, and can never create a
 * cycle (self or own descendant).
 */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category === null || $category->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $category = $this->route('category');
        $companyId = app(CurrentCompany::class)->id();
        $productTypeId = $this->input('product_type_id');

        return [
            'product_type_id' => [
                'required', 'integer',
                Rule::exists('product_types', 'id')->where('company_id', $companyId),
            ],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)
                        ->where('product_type_id', $productTypeId),
                ),
                function (string $attribute, mixed $value, \Closure $fail) use ($category): void {
                    if ($category === null || $value === null || $value === '') {
                        return;
                    }

                    if ((int) $value === $category->id) {
                        $fail('A category cannot be its own parent.');

                        return;
                    }

                    if (in_array((int) $value, $category->descendantIds(), true)) {
                        $fail('A category cannot be moved under one of its own sub-categories.');
                    }
                },
            ],
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('categories', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $category = $this->route('category');

            if ($category === null) {
                return;
            }

            $newType = (int) $this->input('product_type_id');

            if ($newType !== $category->product_type_id && $category->hasChildren()) {
                $validator->errors()->add(
                    'product_type_id',
                    'This category already has sub-categories or products, so its product type cannot change.',
                );
            }
        });
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }

        if ($this->input('parent_id') === '') {
            $this->merge(['parent_id' => null]);
        }
    }

    public function attributes(): array
    {
        return ['code' => 'category code', 'parent_id' => 'parent category'];
    }
}
