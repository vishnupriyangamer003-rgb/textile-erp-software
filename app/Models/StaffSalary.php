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

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * One monthly salary row for one person (PLAN Phase 22).
 *
 * `net` is DERIVED: basic + allowances − deductions, recomputed on every
 * save so it can never drift from its parts (and a hand-supplied value is
 * ignored). Negative money fields are refused at the model layer — typing
 * "-500" into deductions is the classic payroll human error, and it must
 * not reach the database even if a future caller skips validation.
 */
class StaffSalary extends Model
{
    protected $fillable = [
        'staff_id',
        'period_ym',
        'basic',
        'allowances',
        'deductions',
        'net',
        'paid_on',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'staff_id' => 'integer',
            'basic' => 'decimal:2',
            'allowances' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'paid_on' => 'date',
            'created_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $salary): void {
            // An empty allowances/deductions box arrives as null: normalise
            // to zero so the NOT NULL money columns always get a number.
            foreach (['allowances', 'deductions'] as $field) {
                if ($salary->getAttribute($field) === null) {
                    $salary->setAttribute($field, 0);
                }
            }

            foreach (['basic', 'allowances', 'deductions'] as $field) {
                if ((float) $salary->getAttribute($field) < 0) {
                    throw new InvalidArgumentException(
                        ucfirst($field).' for a salary must be zero or more — got '.$salary->getAttribute($field).'.',
                    );
                }
            }

            // net is always derived, never taken from input.
            $salary->net = round(
                (float) $salary->getAttribute('basic')
                + (float) $salary->getAttribute('allowances')
                - (float) $salary->getAttribute('deductions'),
                2,
            );
        });
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
