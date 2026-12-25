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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 27.1 — `x_impersonations`: one row per "Login As" visit (PLAN Phase 27).
 *
 * `ended_at IS NULL` means the visit is still open. Exactly one open row per
 * session is guaranteed by `ImpersonationService`, NOT by a partial unique
 * index: MySQL and SQLite disagree about partial indexes (MySQL ignores
 * `WHERE` on unique indexes entirely), so relying on one would make the rule
 * exist on one engine and vanish on the other. The service closes any row it
 * finds open before opening the next one, and the documented invariant is
 * "at most one open row per actor session".
 *
 * Lives on the Super-Admin connection like every other x_* table and is
 * audited through `x_control_audits` (`control_area = 'impersonation'`),
 * never through `audit_logs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_impersonations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->constrained('companies')
                ->restrictOnDelete();
            // The REAL Super-Admin — never the person being viewed.
            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('impersonated_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'started_at']);
            $table->index(['actor_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_impersonations');
    }
};
