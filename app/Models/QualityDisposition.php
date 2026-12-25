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

/**
 * One disposition decision against a quality hold (PLAN Phase 6, M6).
 *
 * Append-only: `release` / `rework` / `reject` rows consume
 * `goods_receipt_items.held_quantity` until
 *
 *     held_quantity == Σ disposition.quantity
 *
 * Only `release` produces a ledger row (`stock_movement_id`); `rework` and
 * `reject` post nothing, which is what stops a rework loop from
 * double-counting stock (PLAN §8 quality test row).
 */
class QualityDisposition extends Model
{
    use CompanyScoped;

    public const DISPOSITION_RELEASE = 'release';

    public const DISPOSITION_REWORK = 'rework';

    public const DISPOSITION_REJECT = 'reject';

    public const DISPOSITIONS = [
        self::DISPOSITION_RELEASE,
        self::DISPOSITION_REWORK,
        self::DISPOSITION_REJECT,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'inspection_id',
        'goods_receipt_item_id',
        'disposition',
        'quantity',
        'godown_id',
        'location_id',
        'reason',
        'notes',
        'stock_movement_id',
        'disposed_by',
        'disposed_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'inspection_id' => 'integer',
            'goods_receipt_item_id' => 'integer',
            'quantity' => 'float',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'stock_movement_id' => 'integer',
            'disposed_by' => 'integer',
            'disposed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class);
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** The ledger row a `release` became (null for rework / reject). */
    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function disposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by');
    }

    public function isRelease(): bool
    {
        return $this->disposition === self::DISPOSITION_RELEASE;
    }
}
