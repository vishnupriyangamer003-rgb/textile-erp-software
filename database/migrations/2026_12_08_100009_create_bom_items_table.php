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

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bom_version_id')->constrained('bom_versions')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(10);
            $table->foreignId('component_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('component_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('quantity_mode', 16)->default('fixed');
            $table->decimal('fixed_quantity', 20, 6)->nullable();
            $table->foreignId('formula_id')->nullable()->constrained('formulas')->restrictOnDelete();
            $table->foreignId('formula_version_id')->nullable()->constrained('formula_versions')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('wastage_pct', 20, 6)->default(0);
            $table->string('stage_hint', 64)->nullable();
            $table->boolean('is_optional')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['bom_version_id', 'sort_order'], 'bi_version_sort_idx');
            $table->index(['company_id', 'component_product_id'], 'bi_company_comp_prod_idx');
            $table->index(['company_id', 'formula_id'], 'bi_company_formula_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_items');
    }
};
