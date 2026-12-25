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
 * Split destination allocations for accepted GRN stock (PLAN Phase 5, doc §7.4).
 *
 * Each row allocates part (or all) of `accepted_quantity` to a godown/location,
 * captures destination suggestion override metadata, and links to the posted
 * `StockMovement` row once the GRN posts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->cascadeOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('stock_quantity', 20, 6);
            $table->foreignId('suggested_godown_id')->nullable()->constrained('godowns')->nullOnDelete();
            $table->foreignId('suggested_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->boolean('is_override')->default(false);
            $table->string('override_reason', 255)->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overridden_at')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->timestamps();

            $table->index(['goods_receipt_item_id', 'godown_id'], 'gra_item_godown_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_allocations');
    }
};
