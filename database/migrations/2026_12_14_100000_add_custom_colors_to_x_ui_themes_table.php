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
            $table->string('color_mode', 16)->default('preset')->after('design_style');
            $table->string('custom_primary_color', 16)->nullable()->after('color_mode');
            $table->string('custom_accent_color', 16)->nullable()->after('custom_primary_color');
            $table->string('gradient_from', 16)->nullable()->after('custom_accent_color');
            $table->string('gradient_to', 16)->nullable()->after('gradient_from');
            $table->string('gradient_angle', 16)->default('135deg')->after('gradient_to');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('x_ui_themes', function (Blueprint $table): void {
            $table->dropColumn([
                'color_mode',
                'custom_primary_color',
                'custom_accent_color',
                'gradient_from',
                'gradient_to',
                'gradient_angle',
            ]);
        });
    }
};
