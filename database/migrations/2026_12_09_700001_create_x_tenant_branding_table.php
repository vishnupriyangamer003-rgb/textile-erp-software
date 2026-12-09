<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_tenant_branding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique('xtb_company_uniq')->constrained('companies')->restrictOnDelete();
            $table->string('display_name', 80)->nullable();
            $table->string('tagline', 160)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('primary_color', 16)->nullable();
            $table->string('accent_color', 16)->nullable();
            $table->string('footer_text', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_tenant_branding');
    }
};
