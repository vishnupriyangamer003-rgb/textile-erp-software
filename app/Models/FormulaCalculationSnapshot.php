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
use LogicException;

/**
 * Append-only historical formula calculation snapshot (doc §9.3, §15).
 *
 * Rows have no `updated_at` column and are excluded from `config/audit.php` —
 * the snapshot itself is the immutable calculation audit record.
 */
class FormulaCalculationSnapshot extends Model
{
    use CompanyScoped;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'formula_id',
        'formula_version_id',
        'version_no',
        'expression_snapshot',
        'matched_condition_label',
        'inputs_snapshot',
        'raw_result',
        'wastage_pct',
        'wastage_amount',
        'clamped_min',
        'clamped_max',
        'precision',
        'rounding_mode',
        'source_output_unit_id',
        'output_unit_id',
        'final_result',
        'context_type',
        'context_id',
        'calculated_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'formula_id' => 'integer',
            'formula_version_id' => 'integer',
            'version_no' => 'integer',
            'inputs_snapshot' => 'array',
            'raw_result' => 'float',
            'wastage_pct' => 'float',
            'wastage_amount' => 'float',
            'clamped_min' => 'boolean',
            'clamped_max' => 'boolean',
            'precision' => 'integer',
            'source_output_unit_id' => 'integer',
            'output_unit_id' => 'integer',
            'final_result' => 'float',
            'context_id' => 'integer',
            'calculated_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException(
                'Formula calculation snapshots are immutable and cannot be updated.',
            );
        });

        static::deleting(static function (): void {
            throw new LogicException(
                'Formula calculation snapshots are append-only and cannot be deleted.',
            );
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class, 'formula_version_id');
    }

    public function sourceOutputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'source_output_unit_id');
    }

    public function outputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'output_unit_id');
    }

    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }
}
