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
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A measurement dimension (weight, length, area, volume, count, textile
 * families) or a package/container family (doc §6.1). Conversions are only
 * ever legal between two units of the SAME category.
 *
 * Global configuration: deliberately no company_id (see migration docblock).
 */
class UnitCategory extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_convertible',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_convertible' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /** A category still holding units may only be deactivated, not deleted. */
    public function hasChildren(): bool
    {
        return $this->units()->exists();
    }
}
