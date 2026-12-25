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
use Illuminate\Support\Facades\DB;

/**
 * A physical package — a roll, bag, box, bundle, cone or bale (doc §6.3).
 *
 * `original_quantity` is fixed at creation; `available_quantity` shrinks as
 * the package is issued and grows back on return/merge, never below zero
 * (DB CHECK + service guard). The append-only {@see PackageMovement} journal
 * must always reconcile: Σ(after − before) === available_quantity.
 *
 * No soft deletes: a package is stock identity, not a master record.
 */
class InventoryPackage extends Model
{
    use CompanyScoped;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_REJECTED = 'rejected';

    public const QUANTITY_STANDARD = 'standard';

    public const QUANTITY_ACTUAL = 'actual';

    protected $fillable = [
        'company_id',
        'package_code',
        'package_type_id',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'quantity_type',
        'standard_quantity',
        'original_quantity',
        'available_quantity',
        'status',
        'parent_package_id',
        'lineage',
        'godown_id',
        'location_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'standard_quantity' => 'float',
            'original_quantity' => 'float',
            'available_quantity' => 'float',
            'godown_id' => 'integer',
            'location_id' => 'integer',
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

    public function packageType(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'package_type_id');
    }

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    /** The package this one was split / offcut from. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'parent_package_id');
    }

    /** Children born from this package (split / offcut lineage). */
    public function children(): HasMany
    {
        return $this->hasMany(InventoryPackage::class, 'parent_package_id');
    }

    /** Append-only operation journal. */
    public function movements(): HasMany
    {
        return $this->hasMany(PackageMovement::class, 'package_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** Nothing may be issued from a closed or rejected package. */
    public function isIssuable(): bool
    {
        return $this->isOpen() && $this->available_quantity > 0;
    }

    /** Σ of every movement delta — must equal available_quantity (reconciliation). */
    public function movementBalance(): float
    {
        return round(
            (float) $this->movements()->sum(DB::raw('available_after - available_before')),
            6,
        );
    }
}
