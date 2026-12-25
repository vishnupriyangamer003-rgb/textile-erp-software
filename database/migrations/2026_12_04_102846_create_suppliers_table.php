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
 * Supplier master (PLAN Phase 2 M2; consumed by M5 purchase/GRN).
 * `code` unique per company; `tax_number` = GSTIN/VAT — operational data,
 * NOT accounting (PLAN §0 scope: no Accounts & Finance module).
 *
 * Soft-deletes (PLAN §5 "soft-delete only on masters"). The composite
 * unique index is deliberately NOT weakened: a soft-deleted supplier keeps
 * its code reserved forever, so historical documents can never be re-pointed
 * at a different vendor by accident.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 150);
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->string('pincode', 16)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('tax_number', 32)->nullable();
            $table->string('payment_terms', 100)->nullable(); // e.g. "30 days after receipt"
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'is_active']);
            $table->index(['company_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
