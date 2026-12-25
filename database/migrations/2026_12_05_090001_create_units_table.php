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
 * Units — physical measurement units (doc §6.1: kg/g/tonne, metre/cm/yard,
 * m²/ft², litre/ml, piece/dozen, GSM/denier/tex/yarn count …).
 *
 * GLOBAL (no company_id): one catalogue shared by all tenants, seeded by
 * `UnitCatalogueSeeder`. Package/container types live in the packaging
 * category and carry conversions nowhere (they are not physical units).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_category_id')->constrained('unit_categories')->restrictOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->string('symbol', 24)->nullable();
            $table->boolean('is_base')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('code');
            $table->index(['unit_category_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
