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
 * Actual consumption + wastage (PLAN Phase 9, doc 11.2 step 6, doc 15
 * "issued, returned, consumption and wastage must be separately
 * identifiable").
 *
 * Consumption books nothing against stock - the material already left the
 * store as an issue; this row says how much of that issue was actually used
 * (`consumed_quantity`) and how much was lost (`wastage_quantity`). The two
 * are separate columns so the PLAN identity
 *
 *     issued - returned - wastage == consumed
 *
 * is checkable per requirement at any time and is a hard gate on completing
 * the production order (no unaccounted material left on the floor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_consumption_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('material_requirement_id')->constrained('production_material_requirements')->restrictOnDelete();

            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('consumed_quantity', 20, 6);
            $table->decimal('wastage_quantity', 20, 6)->default(0);

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'pcr_company_order_idx');
            $table->index(['material_requirement_id'], 'pcr_requirement_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_consumption_records');
    }
};
