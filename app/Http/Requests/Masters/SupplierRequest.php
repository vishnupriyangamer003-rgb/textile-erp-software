<?php

namespace App\Http\Requests\Masters;

class SupplierRequest extends PartyRequest
{
    protected function table(): string
    {
        return 'suppliers';
    }

    public function rules(): array
    {
        return parent::rules() + [
            // Operational payment note ("30 days after receipt") — not a
            // finance value, so it lives as plain text per PLAN §0 scope.
            'payment_terms' => ['nullable', 'string', 'max:100'],
        ];
    }
}
