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
 * Phase 25.1 — additive login-control columns on `users`.
 *
 * Additive only: `create_users_table` is an R1-protected file and is never
 * edited, exactly like the Phase 23 `allow_crud` flag. Every column has a
 * default so all existing logins keep working the moment this runs.
 *
 *  - `last_login_at`          stamped by the login path (LoginRequest)
 *  - `must_change_password`   set by Super-Admin reset/create; Phase 26 turns
 *                             it into the forced password-change redirect
 *  - `is_active`              block / unblock switch (Phase 25.4)
 *  - `password_changed_at`    the base for Phase 26 password expiry
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('password_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'last_login_at',
                'must_change_password',
                'is_active',
                'password_changed_at',
            ]);
        });
    }
};
