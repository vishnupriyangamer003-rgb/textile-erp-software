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
