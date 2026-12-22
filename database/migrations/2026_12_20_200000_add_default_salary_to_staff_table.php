<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->decimal('default_basic', 14, 2)->nullable()->after('join_date');
            $table->decimal('default_allowances', 14, 2)->nullable()->after('default_basic');
            $table->string('bank_account_hint', 64)->nullable()->after('default_allowances');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn(['default_basic', 'default_allowances', 'bank_account_hint']);
        });
    }
};
