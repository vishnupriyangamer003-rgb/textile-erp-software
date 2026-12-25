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

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formula_variables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('formula_version_id')->constrained('formula_versions')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('label', 120);
            $table->string('data_type', 24)->default('decimal');
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('source_type', 32)->default('manual');
            $table->foreignId('source_attribute_id')->nullable()->constrained('product_attributes')->restrictOnDelete();
            $table->string('default_value', 120)->nullable();
            $table->decimal('min_value', 20, 6)->nullable();
            $table->decimal('max_value', 20, 6)->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['formula_version_id', 'code'], 'fvar_version_code_unique');
            $table->index(['company_id', 'source_attribute_id'], 'fvar_company_attr_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_variables');
    }
};
