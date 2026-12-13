<?php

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
