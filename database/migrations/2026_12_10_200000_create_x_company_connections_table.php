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
        Schema::connection(config('superadmin.connection'))->create('x_company_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->unique('xcc_company_uniq')
                ->constrained('companies')
                ->restrictOnDelete();
            // Runtime name registered into config('database.connections.*') — always `company_{id}`.
            $table->string('connection_name', 64)->unique('xcc_name_uniq');
            $table->string('driver', 16)->default('mysql');
            $table->string('host', 191)->default('127.0.0.1');
            $table->unsignedInteger('port')->default(3306);
            $table->string('database', 191);
            $table->string('username', 64)->nullable();
            // Ciphertext only: read back through the model's `encrypted` cast.
            $table->text('password')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 24)->nullable();
            $table->text('last_test_message')->nullable();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_company_connections');
    }
};
