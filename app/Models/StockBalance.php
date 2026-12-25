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
use App\Support\Inventory\StockPostingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Derived on-hand/reserved quantity per stock address (PLAN Phase 4).
 *
 * NEVER write to this model directly — {@see StockPostingService}
 * updates it inside the same transaction that appends the ledger row, which is
 * what keeps the invariant `balance ≡ Σ ledger` true by construction.
 */
class StockBalance extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'product_id',
        'product_variant_id',
        'godown_id',
        'location_id',
        'quantity',
        'reserved',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'quantity' => 'float',
            'reserved' => 'float',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** What may be issued: on-hand minus what sales has promised. */
    public function available(): float
    {
        return round((float) $this->quantity - (float) $this->reserved, 6);
    }
}
