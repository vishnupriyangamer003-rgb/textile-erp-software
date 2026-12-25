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
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes one audit row for a business change.
 *
 * Called by AuditObserver (which is attached to every class listed in
 * config/audit.php), or directly for actions that are not model events.
 * Sensitive keys (config/audit.php -> redact) never reach the table.
 */
class AuditLogger
{
    public function log(string $action, Model $model, ?array $before, ?array $after, ?array $changed = null): AuditLog
    {
        $request = request();

        // Phase 27.4 — while a Super-Admin is visiting a company login, the
        // row must still name the person who REALLY made the change, with the
        // login being viewed recorded alongside instead of passing as author.
        $impersonation = impersonationContext();

        return AuditLog::create([
            'company_id' => $this->companyIdFor($model),
            // null stays null (no signed-in author, e.g. the seeder) — only a
            // real visit swaps the author for the driving Super-Admin.
            'user_id' => $impersonation === null ? Auth::id() : (int) $impersonation['actor_id'],
            'acting_as' => $impersonation === null ? null : [
                'id' => (int) $impersonation['target_id'],
                'name' => (string) $impersonation['target_name'],
                'email' => (string) $impersonation['target_email'],
                'role' => (string) $impersonation['role'],
            ],
            'auditable_type' => $this->typeFor($model),
            'auditable_id' => (string) $model->getKey(),
            'action' => $action,
            'before' => $before === null ? null : $this->redact($before),
            'after' => $after === null ? null : $this->redact($after),
            'changed' => $changed === null ? null : $this->redact($changed),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'url' => $request?->fullUrl(),
        ]);
    }

    /**
     * Cast-aware snapshot of a model's attributes (hidden keys like passwords
     * are excluded by attributesToArray), optionally from raw source values.
     *
     * @param  array<string, mixed>|null  $rawAttributes
     * @return array<string, mixed>
     */
    public function snapshot(Model $model, ?array $rawAttributes = null, ?array $only = null): array
    {
        $attributes = $rawAttributes === null
            ? $model->attributesToArray()
            : $model->newInstance()->setRawAttributes($rawAttributes, true)->attributesToArray();

        $attributes = $only === null ? $attributes : array_intersect_key($attributes, array_flip($only));

        return $this->redact($attributes);
    }

    /**
     * Replace sensitive values with a marker (keeps the key so the shape of
     * the change stays visible in reports).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function redact(array $attributes): array
    {
        foreach ((array) config('audit.redact', []) as $key) {
            if (array_key_exists($key, $attributes) && $attributes[$key] !== null) {
                $attributes[$key] = '***redacted***';
            }
        }

        return $attributes;
    }

    private function companyIdFor(Model $model): ?int
    {
        $companyId = $model->getAttribute('company_id');

        if ($companyId !== null) {
            return (int) $companyId;
        }

        return app(CurrentCompany::class)->id();
    }

    private function typeFor(Model $model): string
    {
        return config('audit.morph_map')[get_class($model)] ?? class_basename($model);
    }
}
