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
 * Phase 25.1 — `x_user_controls`: the Super-Admin side of a single login.
 *
 * One row per user, created lazily on the first block / lock, exactly like the
 * other lazily-created x_* rows (retention, connection). `users.is_active` is
 * the switch the login path reads; this table carries the *why* and *who*, plus
 * the `failed_attempts` / `locked_until` counters that Phase 26 will own and
 * enforce (Phase 25 only guarantees the columns exist and are honoured).
 *
 * Lives on the Super-Admin connection like every other x_* table — it is
 * written through `x_control_audits`, never through `audit_logs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_user_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->unique('xuc_user_uniq')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('blocked_reason', 500)->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->foreignId('blocked_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_user_controls');
    }
};
