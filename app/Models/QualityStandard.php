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

/**
 * Configurable quality standard (PLAN Phase 6, M6).
 *
 * The header of a criteria set. `applies_to` decides where it is picked up
 * from — `all`, `product_type`, `product`, or `receipt` — which is how
 * "criteria by product type / item / receipt" is expressed.
 */
class QualityStandard extends Model
{
    use CompanyScoped;

    public const APPLIES_ALL = 'all';

    public const APPLIES_PRODUCT_TYPE = 'product_type';

    public const APPLIES_PRODUCT = 'product';

    public const APPLIES_RECEIPT = 'receipt';

    public const APPLIES_TO = [
        self::APPLIES_ALL,
        self::APPLIES_PRODUCT_TYPE,
        self::APPLIES_PRODUCT,
        self::APPLIES_RECEIPT,
    ];

    public const STAGE_RECEIPT = 'receipt';

    public const STAGE_IN_PROCESS = 'in_process';

    public const STAGE_FINAL = 'final';

    public const STAGES = [
        self::STAGE_RECEIPT,
        self::STAGE_IN_PROCESS,
        self::STAGE_FINAL,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'code',
        'name',
        'applies_to',
        'product_type_id',
        'product_id',
        'goods_receipt_id',
        'inspection_stage',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'product_type_id' => 'integer',
            'product_id' => 'integer',
            'goods_receipt_id' => 'integer',
            'is_active' => 'boolean',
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

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(QualityCriterion::class)->orderBy('sort_order');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /** True when this standard is scoped to the given product/type/receipt. */
    public function appliesToContext(?int $productTypeId, ?int $productId, ?int $goodsReceiptId): bool
    {
        return match ($this->applies_to) {
            self::APPLIES_ALL => true,
            self::APPLIES_PRODUCT_TYPE => $productTypeId !== null && $productTypeId === $this->product_type_id,
            self::APPLIES_PRODUCT => $productId !== null && $productId === $this->product_id,
            self::APPLIES_RECEIPT => $goodsReceiptId !== null && $goodsReceiptId === $this->goods_receipt_id,
            default => false,
        };
    }
}
