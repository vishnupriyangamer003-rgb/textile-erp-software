<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Configured production stage (PLAN Phase 9, doc 11.2 step 5; Phase 10
 * groups these into routes). Orders snapshot active stages at creation.
 */
class ProductionStage extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'sort_order',
        'department_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'sort_order' => 'integer',
            'department_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function orderStages(): HasMany
    {
        return $this->hasMany(ProductionOrderStage::class, 'production_stage_id');
    }
}
