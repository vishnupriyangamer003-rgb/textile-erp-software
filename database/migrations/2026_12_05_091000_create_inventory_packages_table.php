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

use App\Support\Units\PackageService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Physical packages (doc §6.3): rolls, bags, boxes, bundles, cones, bales.
 *
 * A package carries its own identity, product/variant, location, stock unit,
 * ORIGINAL quantity and the AVAILABLE quantity that shrinks as it is issued —
 * either from a standard quantity or an actual/variable one (a 45.5 m roll).
 *
 * Lineage: `parent_package_id` + `lineage` record how a package was born
 * (split / offcut / receipt), so package history stays auditable forever.
 *
 * `godown_id` / `location_id` are nullable placeholder columns WITHOUT a
 * foreign key: the location tables arrive in Phase 4 (M4) and the FKs are
 * added with them. Package quantities are decimal(20,6) (PLAN §5) with CHECK
 * (PLAN invariant 2). Non-negativity and available ≤ original are enforced by
 * {@see PackageService} (Blueprint::check() is unavailable
 * in this framework build) and pinned by PackageServiceTest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('package_code', 64);
            /** unit_id pointing at the packaging category (roll, bag, bale …) */
            $table->foreignId('package_type_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            /** unit the quantities are expressed in (the product's stock unit) */
            $table->foreignId('stock_unit_id')->constrained('units')->restrictOnDelete();
            /** 'standard' (declared) or 'actual' (variable, measured) quantity */
            $table->string('quantity_type', 16)->default('actual');
            $table->decimal('standard_quantity', 20, 6)->nullable();
            $table->decimal('original_quantity', 20, 6);
            $table->decimal('available_quantity', 20, 6);
            $table->string('status', 16)->default('open');
            $table->foreignId('parent_package_id')->nullable()->constrained('inventory_packages')->restrictOnDelete();
            $table->string('lineage', 16)->nullable();
            /** Phase 4 placeholders — FKs added with the location tables */
            $table->unsignedBigInteger('godown_id')->nullable()->index();
            $table->unsignedBigInteger('location_id')->nullable()->index();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'package_code']);
            $table->index(['company_id', 'product_id', 'status']);
            $table->index('parent_package_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_packages');
    }
};
