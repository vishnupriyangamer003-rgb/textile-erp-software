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

use App\Models\StockMovement;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock movements — the APPEND-ONLY ledger (PLAN Phase 4, doc §7).
 *
 * Every stock change is exactly one row here, written in the same
 * transaction as its `stock_balances` update. Rows are immutable: no
 * `updated_at` column exists and {@see StockMovement} refuses
 * update/delete events, so the audit trail can never be rewritten.
 *
 * `quantity` is ALWAYS SIGNED and additive:
 *   inward       + (arrived at godown/location)
 *   outward      − (left)
 *   transfer     − on the source row, + on the destination row (a transfer
 *                is written as TWO rows — one per side — sharing
 *                `related_movement_id`, so every address's ledger sums
 *                directly to its balance)
 *   correction   ± (adjustment with a mandatory reason)
 *   reserve      + (promised to a sales order — affects `reserved` only)
 *   unreserve    − (reservation released)
 *
 * Invariants (asserted by tests and by `StockPostingService::assertInvariants()`):
 *   balance.quantity ≡ Σ quantity WHERE type ∈ {inward, outward, transfer, correction}
 *   balance.reserved ≡ Σ quantity WHERE type ∈ {reserve, unreserve}
 *
 * godown_id is RESTRICT: stock history must survive godown deactivation but
 * a godown with ledger rows may never be dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('movement_type', 16);
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('inventory_packages')->nullOnDelete();

            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            /** Second leg of a transfer (Phase 10's department/stage dimension lands here too). */
            $table->foreignId('related_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();

            $table->decimal('quantity', 20, 6);
            $table->decimal('balance_before', 20, 6)->default(0);
            $table->decimal('balance_after', 20, 6)->default(0);

            $table->string('reference', 64)->nullable();
            $table->string('reason')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'product_id', 'godown_id'], 'sm_company_product_godown_index');
            $table->index(['company_id', 'movement_type'], 'sm_company_type_index');
            $table->index(['company_id', 'created_at'], 'sm_company_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
