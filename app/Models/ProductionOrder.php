<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Production order (PLAN Phase 9, doc 11.1/11.2).
 *
 * Lifecycle: draft -> in_progress -> completed | cancelled.
 * Methods: order_based (good output allocated to linked sales lines first,
 * excess stays balance stock) or stock_based (good output straight to
 * stock). All `received_*` columns are rollups of `production_outputs`.
 */
class ProductionOrder extends Model
{
    use CompanyScoped;

    public const METHOD_ORDER_BASED = 'order_based';

    public const METHOD_STOCK_BASED = 'stock_based';

    public const METHODS = [
        self::METHOD_ORDER_BASED,
        self::METHOD_STOCK_BASED,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'company_id',
        'order_number',
        'method',
        'status',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'planned_quantity',
        'received_good_quantity',
        'received_rejected_quantity',
        'received_rework_quantity',
        'received_scrap_quantity',
        'bom_version_id',
        'department_id',
        'started_at',
        'completed_at',
        'cancelled_at',
        'notes',
        'created_by',
        'completed_by',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'stock_unit_id' => 'integer',
            'planned_quantity' => 'float',
            'received_good_quantity' => 'float',
            'received_rejected_quantity' => 'float',
            'received_rework_quantity' => 'float',
            'received_scrap_quantity' => 'float',
            'bom_version_id' => 'integer',
            'department_id' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'created_by' => 'integer',
            'completed_by' => 'integer',
            'cancelled_by' => 'integer',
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

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    public function bomVersion(): BelongsTo
    {
        return $this->belongsTo(BomVersion::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ProductionOrderSalesOrderLink::class, 'production_order_id');
    }

    public function materialRequirements(): HasMany
    {
        return $this->hasMany(ProductionMaterialRequirement::class, 'production_order_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProductionMaterialIssue::class, 'production_order_id');
    }

    public function materialReturns(): HasMany
    {
        return $this->hasMany(ProductionMaterialReturn::class, 'production_order_id');
    }

    public function consumptionRecords(): HasMany
    {
        return $this->hasMany(ProductionConsumptionRecord::class, 'production_order_id');
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(ProductionOutput::class, 'production_order_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ProductionOutputAllocation::class, 'production_order_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProductionOrderStage::class, 'production_order_id');
    }

    /** Job cards / spec sheets dragged onto the order (PLAN 2.1 attach & drop). */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** Sum of good output already claimed by linked sales order lines. */
    public function allocatedQuantity(): float
    {
        return round((float) ProductionOutputAllocation::query()
            ->where('production_order_id', $this->id)
            ->sum('allocated_quantity'), 6);
    }

    /** Good output not yet claimed: `output = allocated + balance`. */
    public function balanceQuantity(): float
    {
        return round(max(0.0, (float) $this->received_good_quantity - $this->allocatedQuantity()), 6);
    }

    /** True when every snapshotted stage row is completed (completion gate). */
    public function allStagesCompleted(): bool
    {
        return ! $this->stages()
            ->where('status', '!=', ProductionOrderStage::STATUS_COMPLETED)
            ->exists();
    }
}
