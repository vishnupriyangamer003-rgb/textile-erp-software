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
 * Configurable quality standards (PLAN Phase 6, M6).
 *
 * A standard is the *header* of a criteria set. `applies_to` decides where it
 * is picked up from, which is how "criteria by product type / item / receipt"
 * is expressed:
 *
 *  - `all`         → every receipt in the company,
 *  - `product_type`→ lines whose product belongs to `product_type_id`,
 *  - `product`     → lines of `product_id`,
 *  - `receipt`     → explicitly attached to `goods_receipt_id`.
 *
 * Standards are master data: soft-scoped by `company_id`, toggled with
 * `is_active`, never hard-deleted once an inspection references them
 * (`restrictOnDelete` on the inspection side).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_standards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 64);
            $table->string('name', 255);
            $table->string('applies_to', 32)->default('all');
            $table->foreignId('product_type_id')->nullable()->constrained('product_types')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained('goods_receipts')->restrictOnDelete();
            $table->string('inspection_stage', 32)->default('receipt');
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'qs_company_code_unique');
            $table->index(['company_id', 'is_active', 'applies_to'], 'qs_company_active_scope_idx');
            $table->index(['company_id', 'product_id'], 'qs_company_product_idx');
            $table->index(['company_id', 'product_type_id'], 'qs_company_ptype_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_standards');
    }
};
