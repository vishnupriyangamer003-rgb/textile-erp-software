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

namespace App\Support\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * One-click Super-Admin maintenance (PLAN Phase 20.2).
 *
 * The software can feel slow or stale when a resolver still serves a cached
 * snapshot, so this wipes every cached setting in one click. It touches the
 * cache store only: sessions, queues, jobs and stored files are untouched, so
 * nobody is signed out and no running work is lost.
 */
class MaintenanceService
{
    /**
     * Flush the cache store and every Super-Admin resolver, then record the
     * event in each company's immutable audit trail.
     *
     * @return int number of companies whose audit trail was written
     */
    public function clearAllCaches(User $actor, ?string $ip = null): int
    {
        $companyIds = Company::query()->pluck('id')->map(fn ($id): int => (int) $id)->values();

        // 1. Persisted snapshots: control, studio and document-template
        //    resolvers all read through Cache::remember().
        Cache::flush();

        // 2. The per-request memory each resolver keeps on top of the cache —
        //    cleared for every instance the container shares during this request.
        foreach ($companyIds as $companyId) {
            app(SuperAdminControlResolver::class)->forget($companyId);
            app(SuperAdminStudioResolver::class)->forget($companyId);
            app(SuperAdminDocumentTemplateResolver::class)->forget($companyId);
        }

        // 3. One immutable audit row per company, so every tenant's trail shows
        //    exactly when its settings were refreshed and by whom.
        foreach ($companyIds as $companyId) {
            XControlAudit::query()->create([
                'company_id' => $companyId,
                'actor_id' => $actor->id,
                'control_area' => 'maintenance',
                'action' => 'cache.cleared',
                'before_state' => null,
                'after_state' => [
                    'cache' => 'flushed',
                    'resolvers' => ['control', 'studio', 'document_template'],
                ],
                'reason' => 'One-click cache clear from the Super-Admin console',
                'ip_address' => $ip,
                'created_at' => now(),
            ]);
        }

        return $companyIds->count();
    }
}
