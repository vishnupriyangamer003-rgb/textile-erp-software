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
 * Production output receipts (PLAN Phase 9, doc 11.5).
 *
 * One row per receipt with the four dispositions kept apart: good, rejected,
 * rework and scrap. Only `good_quantity` posts an `inward` finished-goods
 * movement through StockPostingService (`stock_movement_id`); the other
 * three are counted, not stocked (rejected is inspected out, rework returns
 * to the floor, scrap is waste).
 *
 * `godown_id` is where the good output physically lands - the finished
 * goods address chosen per receipt, separate from the material source
 * addresses used by issues.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();

            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();

            $table->decimal('good_quantity', 20, 6)->default(0);
            $table->decimal('rejected_quantity', 20, 6)->default(0);
            $table->decimal('rework_quantity', 20, 6)->default(0);
            $table->decimal('scrap_quantity', 20, 6)->default(0);

            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'pout_company_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_outputs');
    }
};
