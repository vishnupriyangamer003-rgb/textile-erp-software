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
 * Production order -> sales order line links (PLAN Phase 9, doc 11.1
 * "order-based: production is linked to one or more sales order items").
 *
 * A link claims part of the production order's good output for one sales
 * order line: `linked_quantity` is the claim, `allocated_quantity` the part
 * already received (rolled up from `production_output_allocations`). The
 * excess rule (1000 ordered / 1200 good -> 1000 allocated + 200 balance) is
 * therefore simply `sum(allocated) <= min(good, sum(linked))`.
 *
 * Both sales FKs are RESTRICT: a production claim must survive order
 * bookkeeping - the sales side cancels only when no production is linked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_order_sales_order_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();

            $table->decimal('linked_quantity', 20, 6);
            $table->decimal('allocated_quantity', 20, 6)->default(0);
            $table->timestamps();

            $table->unique(['production_order_id', 'sales_order_item_id'], 'prol_order_item_uniq');
            $table->index(['company_id', 'sales_order_item_id'], 'prol_company_item_idx');
            $table->index(['company_id', 'production_order_id'], 'prol_company_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_order_sales_order_links');
    }
};
