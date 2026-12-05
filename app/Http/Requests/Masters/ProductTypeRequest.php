<?php

namespace App\Http\Requests\Masters;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $productType = $this->route('product_type');

        return $productType === null || $productType->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $productType = $this->route('product_type');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('product_types', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($productType?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    public function attributes(): array
    {
        return ['code' => 'product type code'];
    }
}
