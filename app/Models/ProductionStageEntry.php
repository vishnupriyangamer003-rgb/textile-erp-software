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
use App\Support\Wip\WipPostingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One immutable row of the WIP ledger (PLAN Phase 10, doc 12.3).
 *
 * Appended by {@see WipPostingService} only, always inside
 * the transaction that updates `production_stage_balances`. Like
 * {@see StockMovement} and {@see PackageMovement} this table has no
 * `updated_at` and is NOT in `config/audit.php` — the ledger IS the record,
 * so any `update()`/`delete()` throws instead of writing; a correction is a
 * NEW `adjust` row with a reason.
 *
 * `quantity` is signed and `bucket` says which of the four balances it
 * moves (good | rework | rejected | scrap), which is how rework and scrap
 * stay separate from good WIP (doc 12.4).
 *
 * Stage + department key the balance; godown/location/package only record
 * where the material physically sat (PLAN decision D1 — three distinct
 * dimensions, doc 12.2).
 */
class ProductionStageEntry extends Model
{
    use CompanyScoped;

    public const UPDATED_AT = null;

    public const TYPE_INWARD = 'inward';

    public const TYPE_OUTWARD = 'outward';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_RETURN = 'return';

    public const TYPE_REJECT = 'reject';

    public const TYPE_REWORK = 'rework';

    public const TYPE_SCRAP = 'scrap';

    public const TYPE_ADJUST = 'adjust';

    public const TYPES = [
        self::TYPE_INWARD,
        self::TYPE_OUTWARD,
        self::TYPE_TRANSFER,
        self::TYPE_RETURN,
        self::TYPE_REJECT,
        self::TYPE_REWORK,
        self::TYPE_SCRAP,
        self::TYPE_ADJUST,
    ];

    public const BUCKET_GOOD = 'good';

    public const BUCKET_REWORK = 'rework';

    public const BUCKET_REJECTED = 'rejected';

    public const BUCKET_SCRAP = 'scrap';

    public const BUCKETS = [
        self::BUCKET_GOOD,
        self::BUCKET_REWORK,
        self::BUCKET_REJECTED,
        self::BUCKET_SCRAP,
    ];

    /** Entry types whose quantity must carry a reason (PLAN §2.1 clarity). */
    public const REASON_REQUIRED_TYPES = [
        self::TYPE_ADJUST,
        self::TYPE_REJECT,
        self::TYPE_SCRAP,
    ];

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_order_stage_id',
        'production_stage_id',
        'department_id',
        'type',
        'bucket',
        'quantity',
        'unit_id',
        'godown_id',
        'location_id',
        'package_id',
        'transfer_id',
        'related_entry_id',
        'reference',
        'reason',
        'recorded_by',
        'recorded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_order_stage_id' => 'integer',
            'production_stage_id' => 'integer',
            'department_id' => 'integer',
            'quantity' => 'float',
            'unit_id' => 'integer',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'package_id' => 'integer',
            'transfer_id' => 'integer',
            'related_entry_id' => 'integer',
            'recorded_by' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    /** The ledger is append-only: refuse every attempt to rewrite a row. */
    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException(
                'WIP entries are immutable — post an adjusting entry instead of editing one.',
            );
        });

        static::deleting(static function (): void {
            throw new LogicException(
                'WIP entries are append-only — the stage ledger can never be rewritten.',
            );
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function orderStage(): BelongsTo
    {
        return $this->belongsTo(ProductionOrderStage::class, 'production_order_stage_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'package_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ProductionStageTransfer::class, 'transfer_id');
    }

    /** The other leg / source entry of a rework loop. */
    public function relatedEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_entry_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function requiresReason(): bool
    {
        return in_array($this->type, self::REASON_REQUIRED_TYPES, true);
    }
}
