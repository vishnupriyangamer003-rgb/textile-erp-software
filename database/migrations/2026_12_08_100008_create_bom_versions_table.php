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
        Schema::create('bom_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bom_header_id')->constrained('bom_headers')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 24)->default('draft');
            $table->decimal('base_quantity', 20, 6)->default(1);
            $table->foreignId('yield_unit_id')->constrained('units')->restrictOnDelete();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->text('change_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->unique(['bom_header_id', 'version_no'], 'bv_header_version_unique');
            $table->index(['company_id', 'bom_header_id', 'status'], 'bv_company_hdr_status_idx');
            $table->index(['bom_header_id', 'status', 'effective_from', 'effective_to'], 'bv_effective_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_versions');
    }
};
