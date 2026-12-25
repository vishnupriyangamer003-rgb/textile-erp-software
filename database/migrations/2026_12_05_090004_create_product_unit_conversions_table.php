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
 * Product-specific conversions (doc §6.2): "Product-specific conversions
 * support cases where packaging or product characteristics determine the
 * quantity" — e.g. one roll of THIS fabric = 45 m, one bag of THIS yarn
 * = 25 kg. These rows OVERRIDE the standard catalogue and are the only legal
 * escape hatch from the dimension guard (PLAN §4 Phase 3, invariant: kg↔m is
 * rejected *unless* a validated product-specific calculation supplies the
 * relationship).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('from_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('to_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('factor', 20, 8);
            $table->string('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'from_unit_id', 'to_unit_id'], 'puc_product_from_to_unique');
            $table->index(['company_id', 'from_unit_id', 'to_unit_id'], 'puc_company_from_to_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_conversions');
    }
};
