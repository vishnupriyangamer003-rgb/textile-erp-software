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
 * Material requirements (PLAN Phase 9, doc 11.2 steps 3-4).
 *
 * The PLAN: produced by exploding the order's BOM version for the planned
 * quantity (`source = bom`), or added by hand for BOM-less jobs
 * (`source = manual`). `required_quantity` is in the BOM component's unit;
 * `required_stock_quantity` is the same amount converted to the component's
 * stock unit - every issue/return/consumption row afterwards books stock in
 * stock units only, so the identity
 *
 *     issued - returned - wastage == consumed
 *
 * holds in one unit throughout.
 *
 * No rollup columns here on purpose: actuals live in the issue/return/
 * consumption tables and are SUMmed, so the identity can never drift from
 * what the ledger says.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_material_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();

            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('required_quantity', 20, 6);
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('required_stock_quantity', 20, 6);

            $table->foreignId('bom_item_id')->nullable()->constrained('bom_items')->nullOnDelete();
            $table->string('stage_hint', 64)->nullable();
            $table->boolean('is_optional')->default(false);
            $table->string('source', 16)->default('bom'); // bom | manual
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'pmr_company_order_idx');
            $table->index(['company_id', 'product_id'], 'pmr_company_product_idx');
            $table->index(['production_order_id', 'product_id', 'product_variant_id'], 'pmr_order_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_material_requirements');
    }
};
