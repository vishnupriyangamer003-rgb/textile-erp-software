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
 * Material returns from the floor (PLAN Phase 9, doc 11.4).
 *
 * Mirror of issues: every return posts an `inward` movement through
 * StockPostingService and links it via `stock_movement_id`. Cumulative
 * returns per requirement can never exceed cumulative issues - the service
 * enforces it, this schema just records the fact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_material_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('material_requirement_id')->constrained('production_material_requirements')->restrictOnDelete();

            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('quantity', 20, 6);

            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();

            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'pmrt_company_order_idx');
            $table->index(['material_requirement_id'], 'pmrt_requirement_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_material_returns');
    }
};
