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
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One quality inspection of one lot (PLAN Phase 6, M6).
 *
 * The lot is identified by whichever link applies: a whole GRN, a single
 * receipt line, a package, or a free-text `lot_reference` for in-process and
 * final inspections.
 *
 * The header carries the overall verdict (`result`); individual readings live
 * in `inspection_results`. `quality_standard_id` is copied onto the record so
 * editing a standard later never rewrites history.
 */
class Inspection extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_COMPLETED,
    ];

    public const RESULT_PENDING = 'pending';

    public const RESULT_PASS = 'pass';

    public const RESULT_FAIL = 'fail';

    public const RESULT_HOLD = 'hold';

    public const RESULTS = [
        self::RESULT_PENDING,
        self::RESULT_PASS,
        self::RESULT_FAIL,
        self::RESULT_HOLD,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'inspection_number',
        'quality_standard_id',
        'inspection_stage',
        'goods_receipt_id',
        'goods_receipt_item_id',
        'product_id',
        'product_variant_id',
        'inventory_package_id',
        'lot_reference',
        'inspected_quantity',
        'accepted_quantity',
        'rejected_quantity',
        'held_quantity',
        'unit_id',
        'status',
        'result',
        'defect_summary',
        'notes',
        'inspected_by',
        'inspected_at',
        'completed_by',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'quality_standard_id' => 'integer',
            'goods_receipt_id' => 'integer',
            'goods_receipt_item_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'inventory_package_id' => 'integer',
            'unit_id' => 'integer',
            'inspected_quantity' => 'float',
            'accepted_quantity' => 'float',
            'rejected_quantity' => 'float',
            'held_quantity' => 'float',
            'inspected_by' => 'integer',
            'inspected_at' => 'datetime',
            'completed_by' => 'integer',
            'completed_at' => 'datetime',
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

    public function standard(): BelongsTo
    {
        return $this->belongsTo(QualityStandard::class, 'quality_standard_id');
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function inventoryPackage(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'inventory_package_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(InspectionResult::class);
    }

    public function dispositions(): HasMany
    {
        return $this->hasMany(QualityDisposition::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }
}
