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

use App\Support\Inventory\StockPostingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock balances — the materialised on-hand/reserved quantity per address
 * (PLAN Phase 4).
 *
 * One row per (company, product, variant, godown, location). The balance is
 * pure DERIVED data: it must always equal the sum of its signed ledger rows
 * ({@see StockPostingService::assertInvariants()}), so
 * it is updated inside the same transaction that writes the movement — one
 * transaction = movements + balance, never one without the other.
 *
 * `quantity`  = on-hand (inward − outward ± transfer ± correction)
 * `reserved`  = promised to sales orders but still physically present
 * available    = quantity − reserved (what may be issued)
 *
 * Packages are deliberately NOT part of the key: a location balance
 * aggregates every package (and loose stock) sitting there, while the
 * package dimension stays on `stock_movements.package_id` for tracing and in
 * `inventory_packages` for the physical roll/bale identity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('reserved', 20, 6)->default(0);
            $table->timestamps();

            // The service looks rows up with the exact tuple (whereNull for the
            // nullable dims), so the composite index doubles as its lock target.
            $table->unique(
                ['company_id', 'product_id', 'product_variant_id', 'godown_id', 'location_id'],
                'sb_address_unique',
            );
            $table->index(['company_id', 'product_id'], 'sb_company_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
