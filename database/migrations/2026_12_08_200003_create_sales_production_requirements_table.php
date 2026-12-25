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
 * Sales production requirements (PLAN Phase 8 -> Phase 9 boundary table).
 *
 * Captures structured production shortfalls recorded against confirmed sales
 * order lines so Phase 9 Manufacturing can attach `production_orders` via
 * `production_order_id` without schema rework.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_production_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('required_stock_quantity', 20, 6);
            $table->decimal('available_stock_snapshot', 20, 6)->default(0);
            $table->decimal('allocated_stock_snapshot', 20, 6)->default(0);
            $table->decimal('shortfall_quantity', 20, 6);
            $table->decimal('fulfilled_quantity', 20, 6)->default(0);
            $table->string('status', 32)->default('pending');
            // Phase 9 boundary: nullable & indexed without FK yet (`production_orders` ships in Phase 9).
            $table->unsignedBigInteger('production_order_id')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'sales_order_item_id', 'status'], 'spr_item_status_idx');
            $table->index(['company_id', 'status'], 'spr_company_status_idx');
            $table->index(['production_order_id'], 'spr_prod_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_production_requirements');
    }
};
