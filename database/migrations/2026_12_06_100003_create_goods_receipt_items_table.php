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
 * Goods receipt line items (PLAN Phase 5, doc §7.3–§7.5).
 *
 * Tracks disjoint received / accepted / rejected / held quantities alongside
 * stock-unit accepted quantity, QA status, and suggested storage destination.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('item_classification', 32);
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('received_quantity', 20, 6);
            $table->decimal('accepted_quantity', 20, 6)->default(0);
            $table->decimal('rejected_quantity', 20, 6)->default(0);
            $table->decimal('held_quantity', 20, 6)->default(0);
            $table->decimal('accepted_stock_quantity', 20, 6)->default(0);
            $table->string('quality_status', 32)->default('accepted');
            $table->string('hold_reason', 255)->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('suggested_godown_id')->nullable()->constrained('godowns')->nullOnDelete();
            $table->foreignId('suggested_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('suggestion_rule', 32)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['goods_receipt_id', 'line_no'], 'gri_receipt_line_idx');
            $table->index(['company_id', 'quality_status'], 'gri_company_qa_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
    }
};
