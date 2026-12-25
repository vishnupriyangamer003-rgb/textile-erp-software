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
 * Per-order stage progress (PLAN Phase 9, doc 11.2 step 5, PLAN "completion
 * requires all stages").
 *
 * Snapshot of the company's active stages taken when the production order
 * is created (`name`/`sort_order` copied so later config edits do not
 * rewrite history; `production_stage_id` is nullable + nullOnDelete because
 * an order with a deleted config stage must still complete). The order can
 * only move to `completed` when every row here is `completed`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_order_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('production_stage_id')->nullable()->constrained('production_stages')->nullOnDelete();

            $table->string('name', 64);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 16)->default('pending'); // pending | in_progress | completed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('notes', 500)->nullable();

            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'pos_company_order_idx');
            $table->index(['production_order_id', 'status'], 'pos_order_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_order_stages');
    }
};
