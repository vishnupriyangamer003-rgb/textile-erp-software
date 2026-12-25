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

class AttributeOption extends Model
{
    protected $fillable = [
        'product_attribute_id',
        'value',
        'code',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'product_attribute_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id');
    }

    /**
     * Short, SKU-safe token for this option: explicit `code` wins, otherwise a
     * slug of the value (e.g. "Dark Blue" → "DARKBLUE").
     */
    public function skuToken(): string
    {
        if ($this->code !== null && $this->code !== '') {
            return strtoupper($this->code);
        }

        return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $this->value));
    }
}
