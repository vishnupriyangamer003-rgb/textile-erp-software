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
        Schema::create('formula_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('formula_version_id')->constrained('formula_versions')->cascadeOnDelete();
            $table->unsignedInteger('priority')->default(10);
            $table->string('label', 120);
            $table->text('condition_expression');
            $table->text('override_expression');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['formula_version_id', 'is_active', 'priority'], 'fcond_ver_active_prio_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_conditions');
    }
};
