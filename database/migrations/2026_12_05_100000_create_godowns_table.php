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
 * Godowns — the top level of the stock location hierarchy (PLAN Phase 4,
 * doc §7): every inward/outward/transfer movement must say WHERE the stock
 * sits, and a godown is that "where" (warehouse, store, dyeing floor store).
 *
 * Company-scoped (tenants own their own stores) with a per-company unique,
 * uppercase `code` — the same convention as every other master. Never hard
 * deleted once stock has been posted against it: the ledger FK is RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('godowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('godowns');
    }
};
