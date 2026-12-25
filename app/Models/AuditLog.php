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

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit record. Never updated or deleted by application code —
 * the trail is evidence (PLAN M12 "audit trail").
 */
class AuditLog extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_DELETED = 'deleted';

    protected $fillable = [
        'company_id',
        'user_id',
        'acting_as',
        'auditable_type',
        'auditable_id',
        'action',
        'before',
        'after',
        'changed',
        'ip_address',
        'user_agent',
        'url',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'changed' => 'array',
            'acting_as' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The record this entry describes (resolved from the stored morph alias). */
    public function auditable()
    {
        return $this->morphTo();
    }

    /** Every audit row that belongs to the given model instance. */
    public function scopeForModel(Builder $query, Model $model): Builder
    {
        $alias = config('audit.morph_map')[get_class($model)] ?? class_basename($model);

        return $query->where('auditable_type', $alias)->where('auditable_id', $model->getKey());
    }
}
