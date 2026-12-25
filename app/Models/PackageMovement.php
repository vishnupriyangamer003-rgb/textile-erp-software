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
 * One immutable package operation (doc §6.4): create, receipt, partial
 * issue, return, split, offcut, transfer, merge, relabel, close, reject.
 *
 * PLAN invariant 1 — movements are never edited or deleted — is enforced by
 * schema (no `updated_at` column at all, restrict-on-delete from the journal)
 * and by {@see self::UPDATED_AT} being null so Eloquent never tries to touch
 * the row again after insert.
 */
class PackageMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CREATE = 'create';

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_PARTIAL_ISSUE = 'partial_issue';

    public const TYPE_RETURN = 'return';

    public const TYPE_SPLIT = 'split';

    public const TYPE_OFFCUT = 'offcut';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_MERGE = 'merge';

    public const TYPE_RELABEL = 'relabel';

    public const TYPE_CLOSE = 'close';

    public const TYPE_REJECT = 'reject';

    protected $fillable = [
        'company_id',
        'package_id',
        'movement_type',
        'quantity',
        'available_before',
        'available_after',
        'related_package_id',
        'reference',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'quantity' => 'float',
            'available_before' => 'float',
            'available_after' => 'float',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'package_id');
    }

    public function relatedPackage(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'related_package_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
