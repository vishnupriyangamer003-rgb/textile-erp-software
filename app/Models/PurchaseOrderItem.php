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
 * Purchase order line item (PLAN Phase 5, doc §7.1–§7.2).
 *
 * All receipt totals (`received_quantity`, `accepted_quantity`,
 * `rejected_quantity`, `held_quantity`) are maintained in the line's own
 * `unit_id`. `pendingQuantity()` deducts accepted + held quantities so
 * QA-held stock cannot be over-received by a subsequent GRN while rejected
 * stock still leaves capacity open for replacement receipts.
 */
class PurchaseOrderItem extends Model
{
    use CompanyScoped;

    public const CLASS_DIRECT_FINISHED = 'direct_finished';

    public const CLASS_RAW_MATERIAL = 'raw_material';

    public const CLASS_STAGE_MATERIAL = 'stage_material';

    public const CLASS_PACKAGING = 'packaging';

    public const CLASS_CONSUMABLE = 'consumable';

    public const CLASS_SPARE_PART = 'spare_part';

    public const CLASS_OTHER = 'other';

    public const CLASSIFICATIONS = [
        self::CLASS_DIRECT_FINISHED,
        self::CLASS_RAW_MATERIAL,
        self::CLASS_STAGE_MATERIAL,
        self::CLASS_PACKAGING,
        self::CLASS_CONSUMABLE,
        self::CLASS_SPARE_PART,
        self::CLASS_OTHER,
    ];

    public const CLASSIFICATION_LABELS = [
        self::CLASS_DIRECT_FINISHED => 'Direct finished goods',
        self::CLASS_RAW_MATERIAL => 'Raw material',
        self::CLASS_STAGE_MATERIAL => 'Stage / semi-finished material',
        self::CLASS_PACKAGING => 'Packaging material',
        self::CLASS_CONSUMABLE => 'Consumable',
        self::CLASS_SPARE_PART => 'Spare part',
        self::CLASS_OTHER => 'Other',
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_PARTIALLY_RECEIVED,
        self::STATUS_RECEIVED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'company_id',
        'purchase_order_id',
        'line_no',
        'item_classification',
        'product_id',
        'product_variant_id',
        'unit_id',
        'ordered_quantity',
        'stock_quantity',
        'received_quantity',
        'accepted_quantity',
        'rejected_quantity',
        'held_quantity',
        'expected_date',
        'target_godown_id',
        'target_location_id',
        'target_department_id',
        'specifications',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'purchase_order_id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'unit_id' => 'integer',
            'ordered_quantity' => 'float',
            'stock_quantity' => 'float',
            'received_quantity' => 'float',
            'accepted_quantity' => 'float',
            'rejected_quantity' => 'float',
            'held_quantity' => 'float',
            'expected_date' => 'date',
            'target_godown_id' => 'integer',
            'target_location_id' => 'integer',
            'target_department_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function targetGodown(): BelongsTo
    {
        return $this->belongsTo(Godown::class, 'target_godown_id');
    }

    public function targetLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'target_location_id');
    }

    public function targetDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'target_department_id');
    }

    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /** Remaining order-unit quantity open for receipt (accepted + held deduct from ordered). */
    public function pendingQuantity(): float
    {
        return max(
            0.0,
            round((float) $this->ordered_quantity - (float) $this->accepted_quantity - (float) $this->held_quantity, 6),
        );
    }
}
