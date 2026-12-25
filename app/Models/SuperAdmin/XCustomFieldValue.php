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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XCustomFieldValue extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    protected $table = 'x_custom_field_values';

    protected $fillable = [
        'company_id',
        'custom_field_id',
        'entity_type',
        'entity_id',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(XCustomField::class, 'custom_field_id');
    }
}
