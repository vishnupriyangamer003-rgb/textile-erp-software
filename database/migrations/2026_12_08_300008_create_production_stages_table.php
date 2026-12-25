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
 * Configured production stages (PLAN Phase 9, doc 11.2 step 5 "record
 * progress through configured production stages"; Phase 10 will group these
 * into configurable routes).
 *
 * Company-level master: cutting, sewing, finishing... Each production order
 * snapshots the active stages at creation into `production_order_stages`,
 * so editing this list never rewrites an order already on the floor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 64);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'pst_company_code_uniq');
            $table->index(['company_id', 'is_active', 'sort_order'], 'pst_company_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stages');
    }
};
