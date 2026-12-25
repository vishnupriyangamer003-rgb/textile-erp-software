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
 * Production orders (PLAN Phase 9, doc 11.1/11.2).
 *
 * One row = one manufacturing run of a single product/variant, in either
 * method:
 *   order_based - good output is allocated to linked sales order lines
 *                 first; authorised excess stays as balance finished stock,
 *   stock_based - good output is received straight into available stock.
 *
 * Quantity-only document (no finance columns, same rule as sales orders).
 * The lifecycle is draft -> in_progress -> completed | cancelled; `received_*`
 * columns are ledger rollups of `production_outputs` rows, maintained inside
 * the output transaction so previews never scan child tables twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('order_number', 32);
            $table->string('method', 16); // order_based | stock_based
            $table->string('status', 24)->default('draft'); // draft | in_progress | completed | cancelled

            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('planned_quantity', 20, 6);

            $table->decimal('received_good_quantity', 20, 6)->default(0);
            $table->decimal('received_rejected_quantity', 20, 6)->default(0);
            $table->decimal('received_rework_quantity', 20, 6)->default(0);
            $table->decimal('received_scrap_quantity', 20, 6)->default(0);

            $table->foreignId('bom_version_id')->nullable()->constrained('bom_versions')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('notes', 500)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'order_number'], 'mo_company_number_uniq');
            $table->index(['company_id', 'status'], 'mo_company_status_idx');
            $table->index(['company_id', 'method'], 'mo_company_method_idx');
            $table->index(['company_id', 'product_id'], 'mo_company_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_orders');
    }
};
