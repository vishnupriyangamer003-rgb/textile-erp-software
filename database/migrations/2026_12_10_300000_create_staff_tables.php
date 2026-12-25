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
 * Phase 22 — Staff management (PLAN 22.1): the people who work at the mill.
 *
 * Three company-scoped tables:
 *   - `staff`         one person; `user_id` is an OPTIONAL login link so a
 *                     floor worker without a software account is still tracked.
 *   - `staff_salaries` one row per person per month (`period_ym` = 'YYYY-MM');
 *                     `net` = basic + allowances - deductions and is always
 *                     recomputed by the StaffSalary model, never trusted from
 *                     input. Unique per (staff, month).
 *   - `staff_expenses` day-to-day spends against a person (category/amount).
 *
 * HR payroll/expense fields are deliberately exempt from the operational
 * quantity-only decimal rule (PLAN §5): money here is decimal(…, 2).
 *
 * Salary/expense rows RESTRICT staff deletion — a person with pay history is
 * deactivated by the UI instead, so the history outlives the active record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            /** Optional login link — null for non-login floor workers. */
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('designation', 80)->nullable();
            $table->date('join_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
            $table->index('company_id');
        });

        Schema::create('staff_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            /** 'YYYY-MM' payroll period. */
            $table->string('period_ym', 7);
            $table->decimal('basic', 14, 2);
            $table->decimal('allowances', 14, 2)->default(0);
            $table->decimal('deductions', 14, 2)->default(0);
            /** Derived: basic + allowances - deductions (never stored from input). */
            $table->decimal('net', 14, 2);
            $table->date('paid_on')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['staff_id', 'period_ym']);
            $table->index('period_ym');
        });

        Schema::create('staff_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->date('spent_on');
            $table->string('category', 40);
            $table->decimal('amount', 14, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['staff_id', 'spent_on']);
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_expenses');
        Schema::dropIfExists('staff_salaries');
        Schema::dropIfExists('staff');
    }
};
