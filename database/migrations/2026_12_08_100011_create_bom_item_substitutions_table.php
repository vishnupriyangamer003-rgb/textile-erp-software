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
        Schema::create('bom_item_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bom_item_id')->constrained('bom_items')->cascadeOnDelete();
            $table->foreignId('substitute_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('substitute_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->unsignedInteger('priority')->default(1);
            $table->decimal('conversion_factor', 20, 6)->default(1);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['bom_item_id', 'substitute_product_id', 'substitute_variant_id'], 'bis_item_sub_unique');
            $table->index(['bom_item_id', 'is_active', 'priority'], 'bis_item_prio_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_item_substitutions');
    }
};
