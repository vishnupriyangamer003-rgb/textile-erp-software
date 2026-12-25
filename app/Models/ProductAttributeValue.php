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

class ProductAttributeValue extends Model
{
    protected $fillable = [
        'company_id',
        'product_id',
        'product_attribute_id',
        'value',
        'value_num',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
            'product_attribute_id' => 'integer',
            'value_num' => 'float',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id');
    }

    /**
     * Typed view of the stored text: lists are JSON-decoded, booleans become
     * real booleans, dates stay ISO strings, everything else is plain text.
     */
    public function decodedValue(): mixed
    {
        return match ($this->attribute?->data_type) {
            'multiselect' => json_decode((string) $this->value, true) ?? [],
            'bool' => in_array($this->value, ['1', 'true', 'yes'], true),
            'number', 'decimal', 'measurement' => $this->value_num,
            default => $this->value,
        };
    }

    /** Canonical text as it should be stored for a given type. */
    public static function encodeValue(string $type, mixed $value): ?string
    {
        return match ($type) {
            'multiselect' => json_encode(array_values((array) $value)),
            'bool' => $value ? '1' : '0',
            default => $value === null ? null : (string) $value,
        };
    }
}
