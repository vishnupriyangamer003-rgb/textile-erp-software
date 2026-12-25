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
 * Purchase order line items (PLAN Phase 5, doc §7.1–§7.2).
 *
 * Carries mixed item classifications (`direct_finished`, `raw_material`,
 * `stage_material`, `packaging`, `consumable`, `spare_part`, `other`),
 * order-unit and stock-unit quantities (`decimal(20,6)`), receipt progress
 * totals, and optional target storage destination hints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('item_classification', 32);
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('ordered_quantity', 20, 6);
            $table->decimal('stock_quantity', 20, 6);
            $table->decimal('received_quantity', 20, 6)->default(0);
            $table->decimal('accepted_quantity', 20, 6)->default(0);
            $table->decimal('rejected_quantity', 20, 6)->default(0);
            $table->decimal('held_quantity', 20, 6)->default(0);
            $table->date('expected_date')->nullable();
            $table->foreignId('target_godown_id')->nullable()->constrained('godowns')->nullOnDelete();
            $table->foreignId('target_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('target_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->text('specifications')->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamps();

            $table->index(['purchase_order_id', 'line_no'], 'poi_order_line_idx');
            $table->index(['company_id', 'product_id'], 'poi_company_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
