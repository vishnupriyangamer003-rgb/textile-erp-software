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
