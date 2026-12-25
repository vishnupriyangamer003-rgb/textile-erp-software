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

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formula_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('formula_id')->constrained('formulas')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 24)->default('draft');
            $table->text('expression');
            $table->foreignId('output_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('wastage_pct', 20, 6)->default(0);
            $table->decimal('min_result', 20, 6)->nullable();
            $table->decimal('max_result', 20, 6)->nullable();
            $table->unsignedTinyInteger('precision')->default(6);
            $table->string('rounding_mode', 24)->default('half_up');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->text('change_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->unique(['formula_id', 'version_no'], 'fv_formula_version_unique');
            $table->index(['company_id', 'formula_id', 'status'], 'fv_company_frm_status_idx');
            $table->index(['formula_id', 'status', 'effective_from', 'effective_to'], 'fv_effective_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_versions');
    }
};
