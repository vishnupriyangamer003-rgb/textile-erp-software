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
 * Unit categories — the DIMENSION a unit measures (PLAN Phase 3, doc §6.1).
 *
 * Physical measurement units and package/container types must stay distinct:
 * weight, length, area, volume, count and the textile-specific families are
 * convertible *within* the category only (kg↔m is rejected), while the
 * packaging category (roll, bag, bale …) is deliberately non-convertible —
 * "a package is not a universal physical unit".
 *
 * Categories are GLOBAL on purpose: they are platform configuration shared by
 * every company, so no company_id column exists here (and none may ever be
 * added — conversions must never differ per tenant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64);
            $table->string('name');
            $table->string('description')->nullable();
            /** false → package/container types, never converted by factor */
            $table->boolean('is_convertible')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_categories');
    }
};
