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
 * Quality inspection records (PLAN Phase 6, M6).
 *
 * One row = one inspection of one lot. The lot is identified by whichever
 * link applies: a whole GRN (`goods_receipt_id`), a single receipt line
 * (`goods_receipt_item_id`), a package, or just a free-text batch reference
 * when neither exists (in-process / final inspections).
 *
 * The header carries the *overall* verdict (`result`) while the individual
 * readings live in `inspection_results`. `quality_standard_id` is copied onto
 * the record so editing a standard later never rewrites history — the
 * criteria in force at inspection time are snapshotted on each result row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('inspection_number', 64);
            $table->foreignId('quality_standard_id')->nullable()->constrained('quality_standards')->restrictOnDelete();
            $table->string('inspection_stage', 32)->default('receipt');
            $table->foreignId('goods_receipt_id')->nullable()->constrained('goods_receipts')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->nullable()->constrained('goods_receipt_items')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('inventory_package_id')->nullable()->constrained('inventory_packages')->restrictOnDelete();
            $table->string('lot_reference', 64)->nullable();
            // doc §7.5 / §13.1: an inspection retains the quantities it
            // decided, as a disjoint partition of the inspected quantity —
            //   inspected_quantity == accepted + rejected + held
            // `held` is what feeds the disposition workflow; none of it has
            // entered the stock ledger yet (PLAN Phase 5 isolation).
            $table->decimal('inspected_quantity', 20, 6)->default(0);
            $table->decimal('accepted_quantity', 20, 6)->default(0);
            $table->decimal('rejected_quantity', 20, 6)->default(0);
            $table->decimal('held_quantity', 20, 6)->default(0);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('status', 32)->default('draft');
            $table->string('result', 32)->nullable();
            $table->string('defect_summary', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'inspection_number'], 'ins_company_number_unique');
            $table->index(['company_id', 'status', 'result'], 'ins_company_status_idx');
            $table->index(['company_id', 'goods_receipt_item_id'], 'ins_company_item_idx');
            $table->index(['company_id', 'held_quantity'], 'ins_company_held_idx');
            $table->index(['company_id', 'product_id'], 'ins_company_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
