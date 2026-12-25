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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

class ProductAttribute extends Model
{
    use CompanyScoped;

    /** The full type list (mirrors the migration, used by validation + UI). */
    public const TYPES = ['text', 'number', 'decimal', 'dropdown', 'multiselect', 'bool', 'date', 'measurement'];

    public const TYPE_OPTION_BASED = ['dropdown', 'multiselect'];

    public const TYPE_NUMERIC = ['number', 'decimal', 'measurement'];

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'data_type',
        'description',
        'unit_hint',
        'is_variant',
        'is_required',
        'is_filterable',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'is_variant' => 'boolean',
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class)->orderBy('sort_order')->orderBy('value');
    }

    public function productAttributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    /** dropdown / multiselect draw their values from the option list. */
    public function usesOptions(): bool
    {
        return in_array($this->data_type, self::TYPE_OPTION_BASED, true);
    }

    public function isNumeric(): bool
    {
        return in_array($this->data_type, self::TYPE_NUMERIC, true);
    }

    /** Only option-based attributes can define a variant axis (task 2.4 rule). */
    public function canDefineVariants(): bool
    {
        return (bool) $this->is_variant && $this->usesOptions();
    }

    /** Validation rule making sure the data_type itself is one of the eight. */
    public static function dataTypeRule(): array
    {
        return ['required', Rule::in(self::TYPES)];
    }
}
