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
 * Attribute definitions (the "typed" part of the dynamic master, PLAN Phase 2):
 * every attribute has exactly one data type, and values are validated against
 * it. `is_variant` marks the attributes whose option combinations become
 * product variants (auto-combine in task 2.4).
 */
return new class extends Migration
{
    public const TYPES = ['text', 'number', 'decimal', 'dropdown', 'multiselect', 'bool', 'date', 'measurement'];

    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->string('data_type', 16);            // see self::TYPES
            $table->string('description')->nullable();
            $table->string('unit_hint', 32)->nullable(); // e.g. "cm", formal units arrive in Phase 3
            $table->boolean('is_variant')->default(false);   // participates in variant combinations
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'data_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attributes');
    }
};
