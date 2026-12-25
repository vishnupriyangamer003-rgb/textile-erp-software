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

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One unit (kg, metre, piece, GSM, roll …) inside a {@see UnitCategory}.
 * Global: shared by every company, code unique across the catalogue.
 */
class Unit extends Model
{
    protected $fillable = [
        'unit_category_id',
        'code',
        'name',
        'symbol',
        'is_base',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_base' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(UnitCategory::class, 'unit_category_id');
    }

    /** Conversions starting from this unit. */
    public function outgoingConversions(): HasMany
    {
        return $this->hasMany(UnitConversion::class, 'from_unit_id');
    }

    /** Conversions ending at this unit. */
    public function incomingConversions(): HasMany
    {
        return $this->hasMany(UnitConversion::class, 'to_unit_id');
    }

    /**
     * Package/container types (roll, bag, bale …) live in a non-convertible
     * category: the quantity of a package is product configuration or an
     * actual measurement, never a fixed factor (doc §6.1).
     */
    public function isPackageType(): bool
    {
        return ! ($this->category?->is_convertible ?? false);
    }
}
