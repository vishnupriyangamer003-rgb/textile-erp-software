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

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormulaTest extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'formula_version_id',
        'name',
        'inputs_json',
        'expected_result',
        'tolerance',
        'last_actual_result',
        'last_passed',
        'last_error',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'formula_version_id' => 'integer',
            'inputs_json' => 'array',
            'expected_result' => 'float',
            'tolerance' => 'float',
            'last_actual_result' => 'float',
            'last_passed' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class, 'formula_version_id');
    }
}
