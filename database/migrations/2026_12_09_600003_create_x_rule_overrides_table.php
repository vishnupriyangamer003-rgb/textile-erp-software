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
        Schema::connection(config('superadmin.connection'))->create('x_rule_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique('xro_company_uniq')->constrained('companies')->restrictOnDelete();
            $table->decimal('max_wastage_pct', 8, 4)->nullable();
            $table->unsignedTinyInteger('formula_precision')->nullable();
            $table->boolean('require_qc_before_issue')->default(false);
            $table->boolean('strict_reservation_before_dispatch')->default(false);
            $table->string('po_prefix', 16)->nullable();
            $table->string('mo_prefix', 16)->nullable();
            $table->string('so_prefix', 16)->nullable();
            $table->decimal('approval_qty_threshold', 20, 6)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_rule_overrides');
    }
};
