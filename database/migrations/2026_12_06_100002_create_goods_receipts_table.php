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
 * Goods receipts / GRN headers (PLAN Phase 5, doc §7.3).
 *
 * Supports both PO-backed receipts and standalone receipts (`purchase_order_id`
 * nullable). Posted GRNs are immutable operational records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('grn_number', 64);
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('receipt_date');
            $table->string('supplier_challan_no', 64)->nullable();
            $table->string('vehicle_no', 64)->nullable();
            $table->string('status', 32)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'grn_number'], 'gr_company_number_unique');
            $table->index(['company_id', 'status'], 'gr_company_status_idx');
            $table->index(['company_id', 'purchase_order_id'], 'gr_company_po_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipts');
    }
};
