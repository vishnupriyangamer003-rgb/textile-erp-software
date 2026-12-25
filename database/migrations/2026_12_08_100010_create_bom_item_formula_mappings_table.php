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
        Schema::create('bom_item_formula_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bom_item_id')->constrained('bom_items')->cascadeOnDelete();
            $table->string('variable_code', 64);
            $table->string('source_type', 32);
            $table->foreignId('source_attribute_id')->nullable()->constrained('product_attributes')->restrictOnDelete();
            $table->string('constant_value', 120)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['bom_item_id', 'variable_code'], 'bifm_item_var_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_item_formula_mappings');
    }
};
