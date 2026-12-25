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
 * Configurable production route (PLAN Phase 10, doc 12.1).
 *
 * The ordered stage sequence a product/variant/process follows. Routes are
 * configuration, so scope FKs are `nullOnDelete` and orders snapshot what
 * they need at creation (PLAN decision D6) — editing or deactivating a
 * route only affects FUTURE orders.
 */
class ProductionRoute extends Model
{
    use CompanyScoped;

    public const APPLIES_ALL = 'all';

    public const APPLIES_PRODUCT_TYPE = 'product_type';

    public const APPLIES_PRODUCT = 'product';

    public const APPLIES_VARIANT = 'variant';

    public const APPLIES_PROCESS = 'process';

    /** Least specific first — `RouteResolver` picks the LAST match. */
    public const APPLIES_IN_ORDER = [
        self::APPLIES_ALL,
        self::APPLIES_PROCESS,
        self::APPLIES_PRODUCT_TYPE,
        self::APPLIES_PRODUCT,
        self::APPLIES_VARIANT,
    ];

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'description',
        'applies_to',
        'product_type_id',
        'product_id',
        'product_variant_id',
        'department_id',
        'is_default',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_type_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'department_id' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** The process team this route is for when `applies_to = process`. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Stage rows in sequence order (cascade: deleting a route drops them). */
    public function routeStages(): HasMany
    {
        return $this->hasMany(ProductionRouteStage::class, 'production_route_id');
    }

    /** Orders that were BUILT from this route (their own snapshot is copied). */
    public function orders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class, 'production_route_id');
    }

    /**
     * True when at least one production order was built from this route —
     * the delete guard: such a route must be deactivated, never removed
     * (its orders keep `production_route_code`/`_name` copies).
     */
    public function hasChildren(): bool
    {
        return $this->orders()->exists();
    }

    public function stageCount(): int
    {
        return $this->routeStages()->count();
    }
}
