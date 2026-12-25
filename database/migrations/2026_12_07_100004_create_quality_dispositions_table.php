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
 * Quality-hold dispositions: release / rework / reject (PLAN Phase 6, M6).
 *
 * Held quantity never entered the stock ledger (PLAN Phase 5), so a hold is
 * consumed here, one append-only row at a time:
 *
 *     goods_receipt_item.held_quantity  ==  Σ disposition.quantity
 *
 * with the three outcomes kept apart (PLAN §10 invariant 7):
 *
 *  - `release` — posts the quantity into available stock through
 *    `StockPostingService::receive()` at the chosen godown/location
 *    (`stock_movement_id` records which ledger row it became),
 *  - `rework`  — leaves the hold for rework, posts NOTHING (so a rework loop
 *    can never double-count stock),
 *  - `reject`  — leaves the hold as scrap, posts NOTHING.
 *
 * A disposition without an `inspection_id` is refused by the service: the
 * PLAN test list requires "disposition required to release".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_dispositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('inspection_id')->nullable()->constrained('inspections')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->string('disposition', 32);
            $table->decimal('quantity', 20, 6);
            $table->foreignId('godown_id')->nullable()->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('reason', 255);
            $table->text('notes')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('disposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disposed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'disposition'], 'qdp_company_disp_idx');
            $table->index(['goods_receipt_item_id', 'disposition'], 'qdp_item_disp_idx');
            $table->index(['company_id', 'inspection_id'], 'qdp_company_insp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_dispositions');
    }
};
