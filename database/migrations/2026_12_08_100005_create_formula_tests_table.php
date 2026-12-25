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
        Schema::create('formula_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('formula_version_id')->constrained('formula_versions')->cascadeOnDelete();
            $table->string('name', 120);
            $table->json('inputs_json');
            $table->decimal('expected_result', 20, 6);
            $table->decimal('tolerance', 20, 6)->default(0.000001);
            $table->decimal('last_actual_result', 20, 6)->nullable();
            $table->boolean('last_passed')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();

            $table->unique(['formula_version_id', 'name'], 'ftest_version_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_tests');
    }
};
