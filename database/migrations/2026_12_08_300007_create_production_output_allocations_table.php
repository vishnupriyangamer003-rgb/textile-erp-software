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
 * Good output allocated to sales order lines (PLAN Phase 9, doc 11.1
 * "good output is allocated to the linked order first; any authorised
 * excess remains as balance finished-goods stock", PLAN 11.3 excess rule).
 *
 * A claim row, not a stock movement: good output is already in the godown
 * (its `inward` posted with the output row), and this table says how much of
 * it belongs to which sales order line. Balance stock is therefore the
 * preview identity
 *
 *     good received == allocated + balance
 *
 * with `balance = sum(good) - sum(allocated)`; the 1000/1200 example books
 * 1000 here and leaves 200 as balance. Sales FKs are RESTRICT: production
 * claims outlive sales bookkeeping (Phase 8 already blocks cancelling a
 * sales order with linked production).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_output_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('production_output_id')->constrained('production_outputs')->restrictOnDelete();

            $table->foreignId('sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('allocated_quantity', 20, 6);

            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('allocated_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'poa_company_order_idx');
            $table->index(['sales_order_item_id'], 'poa_item_idx');
            $table->index(['production_output_id'], 'poa_output_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_output_allocations');
    }
};
