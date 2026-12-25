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

namespace App\Support\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Model event → audit row. Registered globally from AppServiceProvider for
 * every class in config('audit.auditable').
 *
 * Guarantees:
 *  - a pure-timestamp save writes nothing (no noise),
 *  - `before` holds the pre-save values, `after` the post-save values,
 *  - the write happens inside the same transaction as the model save, so an
 *    exception rolls both back together.
 */
class AuditObserver
{
    private const TIMESTAMP_KEYS = ['created_at', 'updated_at', 'deleted_at'];

    public function __construct(
        private readonly AuditLogger $logger,
    ) {}

    public function created(Model $model): void
    {
        $this->logger->log(
            AuditLog::ACTION_CREATED,
            $model,
            null,
            $this->logger->snapshot($model),
        );
    }

    public function updated(Model $model): void
    {
        $changed = array_diff(array_keys($model->getChanges()), self::TIMESTAMP_KEYS);

        if ($changed === []) {
            return;
        }

        $original = $model->getRawOriginal();

        $this->logger->log(
            AuditLog::ACTION_UPDATED,
            $model,
            $this->logger->snapshot($model, $original, $changed),
            $this->logger->snapshot($model, null, $changed),
            array_combine($changed, $changed), // key → key, keeps the change set explicit
        );
    }

    public function deleted(Model $model): void
    {
        $this->logger->log(
            AuditLog::ACTION_DELETED,
            $model,
            $this->logger->snapshot($model, $model->getRawOriginal()),
            null,
        );
    }
}
