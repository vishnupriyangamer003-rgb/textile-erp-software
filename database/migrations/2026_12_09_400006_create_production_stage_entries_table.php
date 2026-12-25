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
 * The append-only WIP ledger (PLAN Phase 10, doc 12.3 "every stage movement
 * records inward, outward, transfer, return, rejection or adjustment").
 *
 * ONE row per stage movement, written ONLY by `WipPostingService` in the
 * same transaction that updates `production_stage_balances` — exactly the
 * discipline `stock_movements`/`stock_balances` use (PLAN invariant I1:
 * balance ≡ Σ of its ledger rows, per bucket).
 *
 * Dimensions (doc 12.2 / §15 "department, stage and physical location
 * remain distinct tracking dimensions"):
 *   - `production_stage_id` + `department_id` key the BALANCE (they are
 *     RESTRICT, so history can never lose the dimension it was booked
 *     against),
 *   - `godown_id` / `location_id` / `package_id` are ANNOTATIONS of where
 *     the material physically sat — they are deliberately NOT part of the
 *     balance key (PLAN decision D1).
 *
 * `quantity` is SIGNED and `bucket` says WHICH balance it moves
 * (good | rework | rejected | scrap), so rework and scrap stay separate
 * from good WIP instead of being mixed into it (doc 12.4).
 *
 * Append-only: `created_at` only, no `updated_at`, and the model throws on
 * any update/delete — a correction is a NEW `adjust` row with a reason.
 *
 * `related_entry_id` is `nullOnDelete`: the paired leg of a transfer is
 * identified primarily by `transfer_id` (both legs share it), so the
 * optional back-link must never block a write.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stage_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();

            $table->foreignId('production_order_stage_id')->nullable()
                ->constrained('production_order_stages')->restrictOnDelete();
            // Nullable on purpose (PLAN decision D3): an order created before
            // any stage was configured carries the single default "Production"
            // snapshot row with `production_stage_id = NULL`, and it must still
            // be visible on the WIP board ("no order is ever invisible").
            $table->foreignId('production_stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();

            $table->string('type', 16);              // inward | outward | transfer | return | reject | rework | scrap | adjust
            $table->string('bucket', 16);            // good | rework | rejected | scrap
            $table->decimal('quantity', 20, 6);      // signed: + into the bucket, - out of it
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();

            // Physical place & roll identity — annotations only (D1).
            $table->foreignId('godown_id')->nullable()->constrained('godowns')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('inventory_packages')->nullOnDelete();

            $table->foreignId('transfer_id')->nullable()->constrained('production_stage_transfers')->restrictOnDelete();
            $table->foreignId('related_entry_id')->nullable()->constrained('production_stage_entries')->nullOnDelete();

            $table->string('reference', 32)->nullable();   // MO number
            $table->string('reason', 500)->nullable();     // required for adjust / reject / scrap
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'production_order_id', 'created_at'], 'pse_company_order_idx');
            $table->index(['company_id', 'type'], 'pse_company_type_idx');
            $table->index(
                ['production_order_id', 'production_stage_id', 'department_id', 'bucket'],
                'pse_tuple_idx',
            );
            $table->index(['transfer_id'], 'pse_transfer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stage_entries');
    }
};
