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
use LogicException;

/**
 * One immutable row of the stock ledger (PLAN Phase 4, doc §7).
 *
 * Appended by {@see StockPostingService} only, always
 * inside the transaction that updates `stock_balances`. Like
 * {@see PackageMovement} this table has no `updated_at` and is NOT in
 * `config/audit.php` — the ledger IS the audit trail, so it must never change:
 * any `update()`/`delete()` event throws instead of writing.
 *
 * `quantity` is signed — see the migration docblock for the per-type meaning.
 */
class StockMovement extends Model
{
    use CompanyScoped;

    public const UPDATED_AT = null;

    public const TYPE_INWARD = 'inward';

    public const TYPE_OUTWARD = 'outward';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_CORRECTION = 'correction';

    public const TYPE_RESERVE = 'reserve';

    public const TYPE_UNRESERVE = 'unreserve';

    /** Types that change ON-HAND quantity (Σ of these must equal balance.quantity). */
    public const ON_HAND_TYPES = [
        self::TYPE_INWARD,
        self::TYPE_OUTWARD,
        self::TYPE_TRANSFER,
        self::TYPE_CORRECTION,
    ];

    /** Types that change RESERVED quantity (Σ of these must equal balance.reserved). */
    public const RESERVED_TYPES = [
        self::TYPE_RESERVE,
        self::TYPE_UNRESERVE,
    ];

    protected $fillable = [
        'company_id',
        'movement_type',
        'product_id',
        'product_variant_id',
        'package_id',
        'godown_id',
        'location_id',
        'related_movement_id',
        'department_id',
        'quantity',
        'balance_before',
        'balance_after',
        'reference',
        'reason',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'package_id' => 'integer',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'related_movement_id' => 'integer',
            'department_id' => 'integer',
            'quantity' => 'float',
            'balance_before' => 'float',
            'balance_after' => 'float',
            'user_id' => 'integer',
        ];
    }

    /** The ledger is append-only: refuse every attempt to rewrite a row. */
    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException(
                'Stock movements are immutable — post a correcting movement instead of editing one.',
            );
        });

        static::deleting(static function (): void {
            throw new LogicException(
                'Stock movements are append-only — the ledger can never be rewritten.',
            );
        });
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

    public function package(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'package_id');
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The other leg of a transfer (null for every other type). */
    public function relatedMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'related_movement_id');
    }
}
