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
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Sales order header (PLAN Phase 8, doc §10.1).
 *
 * Quantity-only customer order document — never carries prices, rates, taxes,
 * or receivables columns (PLAN §0/§3). Draft SOs may be soft-deleted while
 * keeping `so_number` permanently reserved; once allocations, production
 * requirements, or dispatches exist, deletion is blocked.
 */
class SalesOrder extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PARTIALLY_DISPATCHED = 'partially_dispatched';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CONFIRMED,
        self::STATUS_PARTIALLY_DISPATCHED,
        self::STATUS_DISPATCHED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'so_number',
        'customer_id',
        'customer_po_no',
        'order_date',
        'requested_delivery_date',
        'status',
        'notes',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'closed_by',
        'closed_at',
        'cancelled_by',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'customer_id' => 'integer',
            'order_date' => 'date',
            'requested_delivery_date' => 'date',
            'created_by' => 'integer',
            'confirmed_by' => 'integer',
            'confirmed_at' => 'datetime',
            'closed_by' => 'integer',
            'closed_at' => 'datetime',
            'cancelled_by' => 'integer',
            'cancelled_at' => 'datetime',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class)->orderBy('line_no');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SalesAllocation::class);
    }

    public function productionRequirements(): HasMany
    {
        return $this->hasMany(SalesProductionRequirement::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function hasChildren(): bool
    {
        return $this->dispatches()->exists()
            || $this->allocations()->exists()
            || $this->productionRequirements()->exists();
    }
}
