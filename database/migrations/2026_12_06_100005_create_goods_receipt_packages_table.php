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
 * Physical packages created during GRN receipt (PLAN Phase 5, doc §7.3).
 *
 * Links each received roll/cone/bale/bag under a GRN allocation to its
 * `InventoryPackage` and `StockMovement` once posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->cascadeOnDelete();
            $table->foreignId('goods_receipt_allocation_id')->nullable()->constrained('goods_receipt_allocations')->cascadeOnDelete();
            $table->foreignId('inventory_package_id')->nullable()->constrained('inventory_packages')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->string('package_code', 64)->nullable();
            $table->foreignId('package_type_id')->constrained('units')->restrictOnDelete();
            $table->string('quantity_type', 16)->default('actual');
            $table->decimal('standard_quantity', 20, 6)->nullable();
            $table->decimal('quantity', 20, 6);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['goods_receipt_item_id', 'goods_receipt_allocation_id'], 'grp_item_alloc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_packages');
    }
};
