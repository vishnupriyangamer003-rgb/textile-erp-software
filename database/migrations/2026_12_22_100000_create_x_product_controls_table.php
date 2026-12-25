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
        $connection = config('superadmin.connection');

        Schema::connection($connection)->create('x_product_controls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->boolean('allow_company_create')->default(true);
            $table->boolean('allow_company_edit')->default(true);
            $table->boolean('allow_company_delete')->default(true);
            $table->boolean('allow_custom_products')->default(true);
            $table->boolean('require_barcode')->default(false);
            $table->boolean('require_category')->default(false);
            $table->string('sku_prefix', 20)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $connection = config('superadmin.connection');
        Schema::connection($connection)->dropIfExists('x_product_controls');
    }
};
