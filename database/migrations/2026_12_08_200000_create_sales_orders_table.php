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
 * Sales orders (PLAN Phase 8, doc §10.1).
 *
 * Quantity-only sales document (PLAN §0/§3: no finance, prices, rates,
 * taxes, or receivables columns). Company-scoped, soft-deletable while
 * draft (with `so_number` remaining permanently reserved), and protected by
 * RESTRICT FKs on company and customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('so_number', 64);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('customer_po_no', 64)->nullable();
            $table->date('order_date');
            $table->date('requested_delivery_date')->nullable();
            $table->string('status', 32)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'so_number'], 'so_company_number_unique');
            $table->index(['company_id', 'status'], 'so_company_status_idx');
            $table->index(['company_id', 'customer_id'], 'so_company_customer_idx');
            $table->index(['company_id', 'order_date'], 'so_company_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_orders');
    }
};
