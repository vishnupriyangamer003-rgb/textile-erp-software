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
 * Per-product unit roles (doc §6.1): "A product can have different purchase,
 * stock, sales and production units." The stock unit is the product's base
 * unit for inventory (it must stay stable once inventory transactions exist —
 * Phase 4 enforces that; this table is where that column lives).
 *
 * Company-scoped because it configures that tenant's product; unit FKs point at
 * the GLOBAL catalogue and null out if a unit is ever removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_unit_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('purchase_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('stock_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('sales_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('production_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->timestamps();

            $table->unique('product_id');
            $table->index(['company_id', 'stock_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_settings');
    }
};
