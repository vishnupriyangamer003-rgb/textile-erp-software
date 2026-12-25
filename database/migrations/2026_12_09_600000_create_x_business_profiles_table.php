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
        Schema::connection(config('superadmin.connection'))->create('x_business_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique('xbp_company_uniq')->constrained('companies')->restrictOnDelete();
            $table->string('business_mode', 32)->default('standard_mill');
            $table->string('operational_status', 32)->default('active');
            $table->decimal('min_bulk_order_qty', 20, 6)->nullable();
            $table->boolean('require_pack_only_dispatch')->default(false);
            $table->boolean('require_partner_approval')->default(false);
            $table->json('custom_labels')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_mode', 'operational_status'], 'xbp_mode_status_idx');
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_business_profiles');
    }
};
