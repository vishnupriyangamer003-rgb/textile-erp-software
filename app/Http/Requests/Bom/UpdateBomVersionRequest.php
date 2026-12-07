<?php

namespace App\Http\Requests\Bom;

use Illuminate\Validation\Rule;

class UpdateBomVersionRequest extends StoreBomRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge($this->bomRules(), [
            'base_quantity' => ['sometimes', 'required', 'numeric', 'min:0.000001'],
            'items' => ['sometimes', 'required', 'array', 'min:1'],
            'code' => ['nullable', 'string', 'max:50'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('company_id', $this->companyId())],
            'product_variant_id' => ['nullable', 'integer'],
        ]);
    }
}
