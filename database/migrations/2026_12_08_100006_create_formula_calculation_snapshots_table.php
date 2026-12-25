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
        Schema::create('formula_calculation_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('formula_id')->constrained('formulas')->restrictOnDelete();
            $table->foreignId('formula_version_id')->constrained('formula_versions')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->text('expression_snapshot');
            $table->string('matched_condition_label', 120)->nullable();
            $table->json('inputs_snapshot');
            $table->decimal('raw_result', 20, 6);
            $table->decimal('wastage_pct', 20, 6);
            $table->decimal('wastage_amount', 20, 6);
            $table->boolean('clamped_min')->default(false);
            $table->boolean('clamped_max')->default(false);
            $table->unsignedTinyInteger('precision');
            $table->string('rounding_mode', 24);
            $table->foreignId('source_output_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('output_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('final_result', 20, 6);
            $table->string('context_type', 64)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'formula_version_id'], 'fcs_company_version_idx');
            $table->index(['company_id', 'context_type', 'context_id'], 'fcs_company_context_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_calculation_snapshots');
    }
};
