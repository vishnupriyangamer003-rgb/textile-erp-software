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
 * Sales order line items (PLAN Phase 8, doc §10.1).
 *
 * `ordered_quantity` is recorded in `unit_id` and converted via `UnitConverter`
 * into the product's authoritative `stock_unit_id` (`stock_quantity`).
 * `dispatched_stock_quantity` tracks posted dispatches in `stock_unit_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('ordered_quantity', 20, 6);
            $table->decimal('stock_quantity', 20, 6);
            $table->decimal('dispatched_stock_quantity', 20, 6)->default(0);
            $table->date('requested_delivery_date')->nullable();
            $table->text('instructions')->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamps();

            $table->index(['sales_order_id', 'line_no'], 'soi_order_line_idx');
            $table->index(['company_id', 'product_id', 'product_variant_id'], 'soi_company_item_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_items');
    }
};
