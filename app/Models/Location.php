<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bin/shelf/rack inside a godown (doc §7) — the optional second half of
 * the stock address. Codes are unique per godown, never per company, and a
 * location always belongs to the company of its godown.
 */
class Location extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'godown_id',
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'godown_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }
}
