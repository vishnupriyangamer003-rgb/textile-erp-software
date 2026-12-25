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
 * Dispatch line items (PLAN Phase 8, doc §10.1).
 *
 * Records each outward line against a SalesOrderItem, optionally consuming a
 * SalesAllocation and/or issuing a physical InventoryPackage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('dispatch_id')->constrained('dispatches')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('sales_allocation_id')->nullable()->constrained('sales_allocations')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('dispatched_quantity', 20, 6);
            $table->decimal('stock_quantity', 20, 6);
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('inventory_package_id')->nullable()->constrained('inventory_packages')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['dispatch_id', 'line_no'], 'di_dispatch_line_idx');
            $table->index(['sales_order_item_id'], 'di_so_item_idx');
            $table->index(['sales_allocation_id'], 'di_allocation_idx');
            $table->index(['inventory_package_id'], 'di_package_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_items');
    }
};
