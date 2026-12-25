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

namespace App\Http\Requests\Quality;

use App\Models\QualityDisposition;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Consume part of a receipt line's quality hold.
 *
 * `QualityService` re-checks every one of these rules under `lockForUpdate()`
 * (the request payload is only the friendly first line of defence): a release
 * additionally needs a godown to release into, and every disposition needs the
 * inspection that decided the hold plus a reason.
 */
class DisposeHoldRequest extends FormRequest
{
    public function authorize(): bool
    {
        $line = $this->route('goods_receipt_item');

        return $line !== null && $line->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'disposition' => ['required', 'string', Rule::in(QualityDisposition::DISPOSITIONS)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:255'],
            'inspection_id' => [
                'required',
                'integer',
                Rule::exists('inspections', 'id')->where('company_id', $companyId),
            ],
            'godown_id' => [
                'required_if:disposition,'.QualityDisposition::DISPOSITION_RELEASE,
                'nullable',
                'integer',
                Rule::exists('godowns', 'id')->where('company_id', $companyId)->where('is_active', true),
            ],
            'location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where('company_id', $companyId)->where('is_active', true),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['reason', 'notes'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        // Only a release lands stock somewhere: rework / reject must not keep
        // an address that would then be silently ignored.
        if ($this->input('disposition') !== QualityDisposition::DISPOSITION_RELEASE) {
            $this->merge(['godown_id' => null, 'location_id' => null]);
        }
    }

    public function attributes(): array
    {
        return [
            'disposition' => 'disposition',
            'quantity' => 'quantity',
            'inspection_id' => 'inspection',
            'godown_id' => 'release godown',
            'location_id' => 'release location',
        ];
    }
}
