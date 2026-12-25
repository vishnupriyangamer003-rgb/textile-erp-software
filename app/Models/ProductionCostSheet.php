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

class ProductionCostSheet extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'material_cost',
        'labor_cost',
        'dyeing_overhead_cost',
        'other_cost',
        'scrap_recovery',
        'total_cost',
        'good_quantity',
        'unit_cost',
        'notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'material_cost' => 'decimal:2',
            'labor_cost' => 'decimal:2',
            'dyeing_overhead_cost' => 'decimal:2',
            'other_cost' => 'decimal:2',
            'scrap_recovery' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'good_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $sheet): void {
            $total = round(
                (float) $sheet->material_cost
                + (float) $sheet->labor_cost
                + (float) $sheet->dyeing_overhead_cost
                + (float) $sheet->other_cost
                - (float) $sheet->scrap_recovery,
                2,
            );
            $sheet->total_cost = max(0, $total);
            $qty = (float) $sheet->good_quantity;
            $sheet->unit_cost = $qty > 0 ? round($sheet->total_cost / $qty, 4) : 0;
        });
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
