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
 * Bind a production order to its route (PLAN Phase 10, decision D6).
 *
 * The order stores the route's id AND copies of its `code`/`name`, so a
 * later route rename, edit or deletion can never rewrite what an in-flight
 * order was actually built from (doc 16.2 "preserve historical transaction
 * snapshots"). The FK is `nullOnDelete` for the same reason: losing the
 * config row must not lose the order's history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->foreignId('production_route_id')->nullable()
                ->constrained('production_routes')->nullOnDelete();
            $table->string('production_route_code', 32)->nullable();
            $table->string('production_route_name', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_route_id');
            $table->dropColumn(['production_route_code', 'production_route_name']);
        });
    }
};
