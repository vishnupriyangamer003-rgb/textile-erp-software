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
 * Phase 29.1 — `x_ui_themes`: one row per company holding the Super-Admin
 * "Custom UI Studio II" presentation bundle (PLAN Phase 29.1).
 *
 * Everything in this table is PRESENTATION ONLY: it changes how values are
 * displayed (theme preset, spacing density, light/dark default, branded
 * sign-in copy/images, locale, date & number formats) and never how values
 * are stored or calculated. The quantity-only invariant and every ledger
 * column stay untouched — `erp_date()` / `erp_number()` format at render
 * time and nothing else.
 *
 * No row = today's defaults (the resolver answers with safe defaults and
 * the layouts emit no extra markup, so an unthemed company's HTML is
 * byte-identical to before this phase).
 *
 * The same batch adds the three additive layout columns PLAN 29.1 lists on
 * `x_dashboard_widgets` (`sort_order` already exists from Phase 17, so it
 * is not re-added): `is_visible`, `column_span`, `area` — together they let
 * the dashboard layout builder order, hide and size studio widgets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_ui_themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->constrained('companies')
                ->restrictOnDelete();

            // Appearance — remapped as CSS custom properties, never a rebuild.
            $table->string('theme_preset', 24)->default('default');
            $table->string('density', 16)->default('comfortable');
            $table->string('default_theme', 16)->default('light');
            $table->boolean('sidebar_collapsed_default')->default(false);

            // Branded sign-in screen (paths are server-generated
            // `branding/{companyId}/…` relative paths — never a raw URL).
            $table->string('login_headline', 120)->nullable();
            $table->string('login_subtext', 240)->nullable();
            $table->string('login_background_path', 255)->nullable();
            $table->string('login_logo_path', 255)->nullable();

            // Presentation formats — rendered through erp_date()/erp_number().
            $table->string('locale', 16)->default('en');
            $table->string('date_format', 32)->default('d M Y');
            $table->string('number_format', 16)->default('1,234.56');

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('company_id', 'xut_company_uniq');
        });

        Schema::connection(config('superadmin.connection'))->table('x_dashboard_widgets', function (Blueprint $table) {
            // 1–3 CSS grid columns the widget spans in the dashboard grid.
            $table->unsignedTinyInteger('column_span')->default(1);
            // 'kpi' renders in the KPI row, 'widget' in the widget grid.
            $table->string('area', 8)->default('widget');
            // Studio "hide this tile" switch — distinct from is_active
            // (deactivate = remove from Studio, hide = keep but don't show).
            $table->boolean('is_visible')->default(true);
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->table('x_dashboard_widgets', function (Blueprint $table) {
            $table->dropColumn(['column_span', 'area', 'is_visible']);
        });

        Schema::connection(config('superadmin.connection'))->dropIfExists('x_ui_themes');
    }
};
