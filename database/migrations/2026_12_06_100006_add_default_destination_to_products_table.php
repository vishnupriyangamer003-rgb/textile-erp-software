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

/**
 * Default storage destination on products (PLAN Phase 5, doc §7.4).
 *
 * Used by DestinationSuggestionService (priority 2: after PO line target,
 * before classification convention). Nullable `nullOnDelete()` so master
 * cleanup never breaks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('default_godown_id')->nullable()->after('description')->constrained('godowns')->nullOnDelete();
            $table->foreignId('default_location_id')->nullable()->after('default_godown_id')->constrained('locations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_location_id');
            $table->dropConstrainedForeignId('default_godown_id');
        });
    }
};
