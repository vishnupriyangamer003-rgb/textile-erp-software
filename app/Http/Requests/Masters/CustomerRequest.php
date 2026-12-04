<?php

namespace App\Http\Requests\Masters;

class CustomerRequest extends PartyRequest
{
    protected function table(): string
    {
        return 'customers';
    }
}
