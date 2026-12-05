<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stored conversion factor: quantity_in_target = quantity_in_source × factor.
 *
 * The row is the *proof* that the relationship was defined (doc §6.1 count
 * rule, §6.2 "only between compatible measurement dimensions"). Identity
 * (kg→kg) needs no row and is answered directly by UnitConverter.
 */
class UnitConversion extends Model
{
    protected $fillable = [
        'from_unit_id',
        'to_unit_id',
        'factor',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'factor' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }

    /** Both units must belong to one category — the dimension guard. */
    public function isDimensionConsistent(): bool
    {
        return $this->fromUnit !== null
            && $this->toUnit !== null
            && $this->fromUnit->unit_category_id === $this->toUnit->unit_category_id;
    }
}
