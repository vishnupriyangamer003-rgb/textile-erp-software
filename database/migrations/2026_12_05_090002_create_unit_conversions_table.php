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
 * Standard conversions (doc §6.1/§6.2): quantity_in_target =
 * quantity_in_source × factor.
 *
 * A row only exists where the relationship is DEFINED — that is the rule for
 * count units (piece↔dozen) and the textile families, and it is why a missing
 * pair (packaging types, or anything never configured) simply does not
 * convert. The dimension guard itself (both units must sit in one category) is
 * enforced by `UnitConverter` and the FormRequests; the unique key on
 * (from_unit_id, to_unit_id) keeps the stored factor unambiguous.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('to_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('factor', 20, 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['from_unit_id', 'to_unit_id']);
            $table->index('to_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_conversions');
    }
};
