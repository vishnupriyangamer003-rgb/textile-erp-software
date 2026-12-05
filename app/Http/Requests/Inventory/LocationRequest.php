<?php

namespace App\Http\Requests\Inventory;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Locations live inside one godown: the code is unique per GODOWN (racks
 * repeat across stores), and both the route's godown (store) and the route's
 * location (update) must belong to the active company.
 */
class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $companyId = app(CurrentCompany::class)->id();

        if (($godown = $this->route('godown')) !== null) {
            return $godown->company_id === $companyId;
        }

        $location = $this->route('location');

        return $location === null || $location->company_id === $companyId;
    }

    public function rules(): array
    {
        $location = $this->route('location');
        $godownId = $this->route('godown')?->id ?? $location?->godown_id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('locations', 'code')
                    ->where('godown_id', $godownId)
                    ->ignore($location?->id),
            ],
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
        return ['code' => 'location code'];
    }
}
