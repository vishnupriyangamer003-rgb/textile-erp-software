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
 * Package movements — the append-only journal of every package operation
 * (doc §6.4: creation, receipt, relabelling, split, partial issue, merge,
 * offcut, transfer, return, rejection, closure).
 *
 * PLAN invariant 1: movements are never edited or deleted. The table has a
 * `created_at` and deliberately NO `updated_at` column (so nothing can even
 * attempt an update through Eloquent — see PackageMovement::UPDATED_AT),
 * and `package_id` is restrict-on-delete so history survives forever.
 *
 * `available_before` / `available_after` make each row self-reconciling:
 * Σ (after − before) must always equal the package's current availability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('inventory_packages')->restrictOnDelete();
            $table->string('movement_type', 24);
            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('available_before', 20, 6);
            $table->decimal('available_after', 20, 6);
            /** counterpart package for split/offcut/merge lineage */
            $table->foreignId('related_package_id')->nullable()->constrained('inventory_packages')->nullOnDelete();
            $table->string('reference')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'movement_type']);
            $table->index('related_package_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_movements');
    }
};
