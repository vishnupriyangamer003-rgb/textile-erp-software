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
 * Measurable criteria belonging to a quality standard (PLAN Phase 6, M6).
 *
 * Each row is one thing an inspector measures. Numeric criteria carry an
 * optional inclusive band (`min_value`/`max_value`) and the unit the reading
 * is taken in; `is_mandatory` criteria make the parent inspection fail when
 * no reading is supplied.
 *
 * `data_type` mirrors the typed-attribute vocabulary from Phase 2 so the
 * result validator can reuse the same rules (decimal / integer / boolean /
 * text / date / measurement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('quality_standard_id')->constrained('quality_standards')->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('data_type', 32)->default('decimal');
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('min_value', 20, 6)->nullable();
            $table->decimal('max_value', 20, 6)->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('help_text', 255)->nullable();
            $table->timestamps();

            $table->index(['quality_standard_id', 'sort_order'], 'qc_standard_order_idx');
            $table->index(['company_id', 'is_mandatory'], 'qc_company_mandatory_idx');
            // Two rows with the same name under one standard would make the
            // result set ambiguous — readings must be attributable.
            $table->unique(['quality_standard_id', 'name'], 'qcx_standard_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_criteria');
    }
};
