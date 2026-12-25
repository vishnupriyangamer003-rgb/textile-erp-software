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
use Illuminate\Database\Eloquent\Relations\HasMany;

class XCustomField extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const TYPES = ['text', 'number', 'decimal', 'date', 'select', 'checkbox'];

    public const ENTITIES = [
        'products' => 'Products',
        'suppliers' => 'Suppliers',
        'customers' => 'Customers',
        'purchase_orders' => 'Purchase Orders',
        'sales_orders' => 'Sales Orders',
        'production_orders' => 'Production Orders',
    ];

    protected $table = 'x_custom_fields';

    protected $fillable = [
        'company_id',
        'entity_type',
        'field_key',
        'field_label',
        'field_type',
        'options',
        'is_required',
        'show_in_table',
        'sort_order',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'show_in_table' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(XCustomFieldValue::class, 'custom_field_id');
    }
}
