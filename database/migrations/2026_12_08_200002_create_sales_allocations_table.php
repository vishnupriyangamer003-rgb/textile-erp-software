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
 * Sales stock allocations (PLAN Phase 8, doc §10.1).
 *
 * Links confirmed sales order lines to reserved stock at a specific
 * (godown, location) address. Stock reservation changes happen exclusively via
 * `StockPostingService::reserve()` / `StockPostingService::release()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->decimal('allocated_stock_quantity', 20, 6);
            $table->decimal('dispatched_stock_quantity', 20, 6)->default(0);
            $table->decimal('released_stock_quantity', 20, 6)->default(0);
            $table->string('status', 32)->default('active');
            $table->foreignId('reserve_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('allocated_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'sales_order_item_id', 'status'], 'sa_item_status_idx');
            $table->index(['company_id', 'product_id', 'godown_id', 'location_id'], 'sa_address_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_allocations');
    }
};
