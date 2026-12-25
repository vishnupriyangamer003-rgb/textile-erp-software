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
 * Configurable production routes (PLAN Phase 10, doc 12.1).
 *
 * A route is the ordered sequence of stages a product/variant/process must
 * pass through (illustrative fabric route: yarn preparation -> weaving ->
 * dyeing -> finishing -> inspection -> packing). Stages and sequence are
 * data, never code.
 *
 * `applies_to` picks WHO the route is for (doc 12.1 "configurable by
 * product type, product, variant or process"):
 *   all          - fallback for every order of the company,
 *   product_type - `product_type_id`,
 *   product      - `product_id`,
 *   variant      - `product_variant_id`,
 *   process      - `department_id` (the responsible process team).
 *
 * Scope FKs are `nullOnDelete` because a route is configuration: retiring
 * the master it points at must not destroy the route that references it.
 * Orders snapshot what they need (PLAN decision D6), so editing or
 * deactivating a route only ever affects FUTURE orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

            $table->string('code', 32);
            $table->string('name', 64);
            $table->string('description', 500)->nullable();

            $table->string('applies_to', 16)->default('all'); // all | product_type | product | variant | process
            $table->foreignId('product_type_id')->nullable()->constrained('product_types')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();

            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'prt_company_code_uniq');
            $table->index(['company_id', 'is_active', 'applies_to'], 'prt_company_active_idx');
            $table->index(['company_id', 'product_type_id'], 'prt_company_ptype_idx');
            $table->index(['company_id', 'product_id'], 'prt_company_product_idx');
            $table->index(['company_id', 'product_variant_id'], 'prt_company_variant_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_routes');
    }
};
