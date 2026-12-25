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
 * One row per (product, attribute) answer.
 *
 * `value`     – canonical text. JSON-encoded only for `multiselect`, plain for
 *               every other type (validation lives in TypedAttributeValidator).
 * `value_num` – numeric mirror for number / decimal / measurement so range and
 *               sort queries stay cheap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_attribute_id')->constrained()->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->decimal('value_num', 20, 6)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'product_attribute_id']);
            // NOTE: no index on `value` (TEXT) — MySQL caps key length at 3072
            // bytes; lookups always come through product_attribute_id / product_id.
            $table->index(['company_id', 'value_num']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute_values');
    }
};
