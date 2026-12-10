<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_retention_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->unique('xrs_company_uniq')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->unsignedInteger('trash_days')->default(30);
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_retention_settings');
    }
};
