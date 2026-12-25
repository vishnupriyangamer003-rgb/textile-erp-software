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
        Schema::connection(config('superadmin.connection'))->create('x_tenant_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique('xtl_company_uniq')->constrained('companies')->restrictOnDelete();
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_godowns')->nullable();
            $table->unsignedInteger('max_products')->nullable();
            $table->unsignedInteger('max_attachment_mb')->nullable();
            $table->unsignedInteger('max_daily_orders')->nullable();
            $table->boolean('allow_negative_stock_exception')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_tenant_limits');
    }
};
