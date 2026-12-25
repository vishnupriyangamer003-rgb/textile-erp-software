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
    public function getConnection(): ?string
    {
        return config('superadmin.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('x_ui_themes', function (Blueprint $table): void {
            $table->string('design_style', 32)->default('default')->after('theme_preset');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('x_ui_themes', function (Blueprint $table): void {
            $table->dropColumn('design_style');
        });
    }
};
