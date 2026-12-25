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

/**
 * A day-to-day expense spent against a person (PLAN Phase 22) — canteen
 * advances, travel, medical, festival advances and similar HR spends.
 *
 * Company scoping comes through the parent Staff record (a salary/expense
 * row can only exist against a staff of some company, and staff deletion
 * is blocked while history exists).
 */
class StaffExpense extends Model
{
    protected $fillable = [
        'staff_id',
        'spent_on',
        'category',
        'amount',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'staff_id' => 'integer',
            'spent_on' => 'date',
            'amount' => 'decimal:2',
            'created_by' => 'integer',
        ];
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
