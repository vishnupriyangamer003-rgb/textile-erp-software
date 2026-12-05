<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product-specific conversion (doc §6.2): packaging or product
 * characteristics determine the quantity, e.g. 1 roll of THIS fabric = 45 m.
 *
 * Overrides the standard catalogue — the ONLY legal way to relate otherwise
 * incompatible dimensions (kg↔m is otherwise rejected).
 */
class ProductUnitConversion extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'product_id',
        'from_unit_id',
        'to_unit_id',
        'factor',
        'note',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
            'factor' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }
}
