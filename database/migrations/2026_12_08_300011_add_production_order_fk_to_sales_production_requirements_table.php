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
 * Close the Phase 8 -> Phase 9 boundary: `sales_production_requirements.
 * production_order_id` was shipped in Phase 8 as a bare indexed column
 * ("Phase 9 boundary: ... `production_orders` ships in Phase 9"); now that
 * the table exists, the real FK lands.
 *
 * restrictOnDelete matches the Phase 8 guard already in SalesOrderService
 * (a sales order with production linked may not be cancelled): production
 * history is never orphaned by a delete. On SQLite (the test driver)
 * adding a foreign key to an existing table is a documented no-op in
 * Laravel's SQLite grammar - the constraint applies on MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_production_requirements', function (Blueprint $table) {
            $table->foreign('production_order_id')
                ->references('id')
                ->on('production_orders')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_production_requirements', function (Blueprint $table) {
            $table->dropForeign(['production_order_id']);
        });
    }
};
