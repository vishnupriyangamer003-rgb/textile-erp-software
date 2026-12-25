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
 * Sales dispatches (PLAN Phase 8, doc §10.1).
 *
 * Quantity-only outward delivery document tied to a confirmed SalesOrder.
 * Drafts may be deleted; once posted, dispatches are immutable (no softDeletes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('dispatch_number', 64);
            $table->foreignId('sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('dispatch_date');
            $table->string('delivery_reference', 64)->nullable();
            $table->string('vehicle_no', 64)->nullable();
            $table->string('status', 32)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'dispatch_number'], 'dsp_company_number_unique');
            $table->index(['company_id', 'sales_order_id'], 'dsp_company_so_idx');
            $table->index(['company_id', 'status'], 'dsp_company_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatches');
    }
};
