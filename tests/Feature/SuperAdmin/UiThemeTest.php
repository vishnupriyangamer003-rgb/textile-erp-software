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

namespace Tests\Feature\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XUiTheme;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminUiThemeResolver;
use App\Support\SuperAdmin\SuperAdminUiThemeService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 29 — Custom UI Studio II: theme presets, branded sign-in page and
 * the dashboard layout builder.
 *
 * Presentation only: every assertion here is about RENDERED strings and
 * audited control-plane writes. Nothing may rewrite a stored value or the
 * quantity-only invariant.
 */
class UiThemeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $superAdmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        // One company on purpose: outside a company scope (the sign-in page)
        // the theme resolver falls back to the ONLY company, so a
        // single-tenant mill's login is branded.
        $this->company = Company::create(['code' => 'UIT1', 'name' => 'Sri Lakshmi Mills', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->company->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->admin = User::factory()->create(['company_id' => $this->company->id]);
        $this->admin->assignRole('admin');
    }

    /**
     * Direct row insert (bypassing the audited writer) + resolver forget,
     * so later assertions see the new bundle immediately.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeTheme(array $overrides = []): XUiTheme
    {
        $theme = XUiTheme::query()->updateOrCreate(['company_id' => $this->company->id], array_merge([
            'theme_preset' => 'soft',
            'density' => 'comfortable',
            'default_theme' => 'system',
            'sidebar_collapsed_default' => false,
            'locale' => 'en',
            'date_format' => 'd M Y',
            'number_format' => '1,234.56',
        ], $overrides));

        app(SuperAdminUiThemeResolver::class)->forget($this->company->id);

        return $theme;
    }

    /**
     * @return array<string, mixed>
     */
    private function validThemePayload(array $overrides = []): array
    {
        return array_merge([
            'theme_preset' => 'contrast',
            'density' => 'compact',
            'default_theme' => 'dark',
            'sidebar_collapsed_default' => '1',
            'login_headline' => 'Welcome to Sri Lakshmi Mills',
            'login_subtext' => 'Mill operations workspace for the spinning and dyeing division.',
            'locale' => 'hi',
            'date_format' => 'Y-m-d',
            'number_format' => '1.234,56',
            'reason' => 'Apply the branded theme for Sri Lakshmi Mills',
        ], $overrides);
    }

    public function test_theme_block_density_and_server_defaults_render_in_the_app_shell(): void
    {
        $this->makeTheme([
            'theme_preset' => 'soft',
            'density' => 'compact',
            'default_theme' => 'dark',
            'sidebar_collapsed_default' => true,
            'locale' => 'hi',
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));

        $response->assertOk();
        // CSS-variable theme block (preset soft = #7c3aed) — variables only,
        // one build serves every theme (§11.6).
        $response->assertSee('--brand-primary: #7c3aed;', false);
        $response->assertSee('--brand-accent: #0891b2;', false);
        $response->assertSee('--swal2-confirm-button-background-color: var(--brand-primary);', false);
        // Density attribute consumed by the .erp-table compact rule.
        $response->assertSee('data-density="compact"', false);
        // html lang from the company locale.
        $response->assertSee('lang="hi"', false);
        // Pre-paint server defaults: dark theme + collapsed sidebar.
        $response->assertSee('const serverDefault = "dark";', false);
        $response->assertSee('window.__ERP_SIDEBAR_DEFAULT = true', false);
    }

    public function test_company_without_a_theme_row_renders_exactly_the_default_shell(): void
    {
        // Guest sign-in first (no auth state yet): default wording, no theme block.
        $login = $this->get('/login');
        $login->assertOk();
        $login->assertDontSee('--brand-primary', false);
        $login->assertSee('Welcome back');
        $login->assertSee('Enter your username or email to access your workspace.');

        // No theme row anywhere: zero extra markup, identical to pre-Phase-29.
        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertDontSee('data-density', false);
        $response->assertDontSee('--brand-primary', false);
        $response->assertDontSee('lang="hi"', false);
        $response->assertSee('const serverDefault = null;', false);
    }

    public function test_guest_layout_applies_the_theme_block_and_server_default_theme(): void
    {
        $this->makeTheme([
            'theme_preset' => 'contrast',
            'default_theme' => 'light',
            'login_headline' => 'Sri Lakshmi Mills · Staff Sign in',
            'login_subtext' => 'Use your mill credentials to open the workspace.',
        ]);

        $login = $this->get('/login');

        $login->assertOk();
        $login->assertSee('--brand-primary: #1d4ed8;', false);
        $login->assertSee('const serverDefault = "light";', false);
        // Branded copy replaces the default wording (escaped on output).
        $login->assertSee('Sri Lakshmi Mills · Staff Sign in');
        $login->assertSee('Use your mill credentials to open the workspace.');
        $login->assertDontSee('Welcome back');
    }

    public function test_sign_in_background_renders_only_for_a_stored_server_generated_path(): void
    {
        Storage::fake('public');

        $this->makeTheme(['login_background_path' => "branding/{$this->company->id}/wall.jpg"]);
        $login = $this->get('/login');
        $login->assertOk();
        $login->assertSee('background-image', false);
        $login->assertSee('/storage/branding/'.$this->company->id.'/wall.jpg', false);

        // A hostile value that somehow reached the column must never render.
        $this->makeTheme(['login_background_path' => 'javascript:alert(1)']);
        $poisoned = $this->get('/login');
        $poisoned->assertOk();
        $poisoned->assertDontSee('javascript:alert(1)', false);
        $poisoned->assertDontSee('background-image', false);
    }

    public function test_dashboard_widget_layout_area_visibility_and_span_are_honored(): void
    {
        XDashboardWidget::query()->create([
            'company_id' => $this->company->id,
            'title' => 'Trial Banner Tile',
            'body' => 'Hidden from the dashboard by the layout builder.',
            'tone' => 'info',
            'sort_order' => 0,
            'is_active' => true,
            'is_visible' => false,
            'column_span' => 1,
            'area' => 'widget',
        ]);
        XDashboardWidget::query()->create([
            'company_id' => $this->company->id,
            'title' => 'Dispatch Cut-off KPI',
            'body' => 'Pinned into the KPI row.',
            'tone' => 'warning',
            'sort_order' => 0,
            'is_active' => true,
            'is_visible' => true,
            'column_span' => 1,
            'area' => 'kpi',
        ]);
        XDashboardWidget::query()->create([
            'company_id' => $this->company->id,
            'title' => 'Cotton Price Alert',
            'body' => 'Wide tile in the widget grid.',
            'tone' => 'brand',
            'sort_order' => 1,
            'is_active' => true,
            'is_visible' => true,
            'column_span' => 2,
            'area' => 'widget',
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Dispatch Cut-off KPI');
        $response->assertSee('Cotton Price Alert');
        // Hidden tile keeps its row but never renders for staff.
        $response->assertDontSee('Trial Banner Tile');
        // KPI-area tile renders inside the KPI row, before the widget grid.
        $response->assertSeeInOrder(['Dispatch Cut-off KPI', 'Cotton Price Alert']);
        // column_span = 2 maps to the grid span class.
        $response->assertSee('md:col-span-2', false);
    }

    public function test_theme_update_is_validated_audited_and_writes_one_row_per_company(): void
    {
        // Missing reason → validation error, nothing written.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), $this->validThemePayload(['reason' => '']))
            ->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('x_ui_themes', 0);

        // Blank enum → refused by the whitelist, nothing written.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), $this->validThemePayload(['theme_preset' => 'hacker']))
            ->assertSessionHasErrors('theme_preset');
        $this->assertDatabaseCount('x_ui_themes', 0);

        // Valid payload → one row + one audit with the reason.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), $this->validThemePayload())
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'theme']));

        $theme = XUiTheme::query()->where('company_id', $this->company->id)->first();
        $this->assertNotNull($theme);
        $this->assertSame('contrast', $theme->theme_preset);
        $this->assertSame('compact', $theme->density);
        $this->assertSame('dark', $theme->default_theme);
        $this->assertSame('hi', $theme->locale);
        $this->assertSame('Y-m-d', $theme->date_format);
        $this->assertSame('1.234,56', $theme->number_format);

        $audit = XControlAudit::query()
            ->where('company_id', $this->company->id)
            ->where('control_area', 'ui_theme')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('created', $audit->action);
        $this->assertSame('Apply the branded theme for Sri Lakshmi Mills', $audit->reason);

        // A second save updates the SAME row (one row per company) and
        // records an "updated" audit.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), $this->validThemePayload(['theme_preset' => 'compact_dense', 'reason' => 'Switch to compact slate']))
            ->assertRedirect();

        $this->assertSame(1, XUiTheme::query()->where('company_id', $this->company->id)->count());
        $this->assertSame(
            'updated',
            XControlAudit::query()->where('control_area', 'ui_theme')->latest('id')->first()->action
        );
    }

    public function test_brand_image_uploads_pass_the_mime_size_gates_and_hostile_paths_are_refused(): void
    {
        Storage::fake('public');

        $service = app(SuperAdminUiThemeService::class);
        $payload = ['theme_preset' => 'soft', 'density' => 'comfortable', 'default_theme' => 'system', 'locale' => 'en', 'date_format' => 'd M Y', 'number_format' => '1,234.56'];

        // Oversize (> 2 MB) → refused before anything touches disk.
        try {
            $service->upsert($this->company, $payload, $this->superAdmin, 'Oversize upload', null, UploadedFile::fake()->create('big.png', 3000));
            $this->fail('An oversize image must be refused.');
        } catch (SuperAdminException $exception) {
            $this->assertStringContainsString('2 MB', $exception->getMessage());
        }

        // Wrong content (not an image) → refused by the MIME allowlist.
        try {
            $service->upsert($this->company, $payload, $this->superAdmin, 'Wrong mime upload', null, UploadedFile::fake()->create('evil.png', 8, 'text/plain'));
            $this->fail('A non-image upload must be refused.');
        } catch (SuperAdminException $exception) {
            $this->assertStringContainsString('JPG, PNG or WebP', $exception->getMessage());
        }

        $this->assertDatabaseCount('x_ui_themes', 0);

        // Hostile stored paths (javascript:/data:) are refused by the
        // sanitizer — they can never reach a src/href/url().
        foreach (['javascript:alert(1)', 'data:text/html,<script>x</script>', 'https://evil.example/x.png', "branding/{$this->company->id}/../other.png"] as $hostile) {
            try {
                $service->upsert($this->company, $payload + ['login_logo_path' => $hostile], $this->superAdmin, 'Hostile path');
                $this->fail("Hostile path [{$hostile}] must be refused.");
            } catch (SuperAdminException) {
                $this->assertTrue(true);
            }
        }

        // A valid PNG upload is stored under branding/{companyId}/ with a
        // server-generated name, and the theme row records that path.
        $theme = $service->upsert($this->company, $payload, $this->superAdmin, 'Branded logo', null, UploadedFile::fake()->image('logo.png', 40, 40));
        $this->assertMatchesRegularExpression('#^branding/'.$this->company->id.'/[0-9a-f-]+\.png$#', (string) $theme->login_logo_path);
        Storage::disk('public')->assertExists($theme->login_logo_path);

        // Path belongs to ANOTHER company → refused.
        try {
            $service->upsert($this->company, $payload + ['login_logo_path' => 'branding/999/steal.png'], $this->superAdmin, 'Cross company path');
            $this->fail('A path from another company must be refused.');
        } catch (SuperAdminException) {
            $this->assertTrue(true);
        }
    }

    public function test_widget_layout_update_is_audited_and_cross_company_widgets_are_refused(): void
    {
        $widget = XDashboardWidget::query()->create([
            'company_id' => $this->company->id,
            'title' => 'Layout Me',
            'body' => 'Body',
            'tone' => 'info',
            'sort_order' => 5,
            'is_active' => true,
            'is_visible' => true,
            'column_span' => 1,
            'area' => 'widget',
        ]);

        // Blank reason → refused, nothing written.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.widgets.layout.update', $this->company), [
                'layout' => [['id' => $widget->id, 'sort_order' => 1, 'is_visible' => '1', 'column_span' => 3, 'area' => 'kpi']],
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');
        $this->assertSame(5, (int) $widget->fresh()->sort_order);

        // Valid layout write → fields persisted + audited with the reason.
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.widgets.layout.update', $this->company), [
                'layout' => [['id' => $widget->id, 'sort_order' => 1, 'is_visible' => '1', 'column_span' => 3, 'area' => 'kpi']],
                'reason' => 'Pin the layout tile into the KPI row',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'theme']));

        $fresh = $widget->fresh();
        $this->assertSame(1, (int) $fresh->sort_order);
        $this->assertSame(3, (int) $fresh->column_span);
        $this->assertSame('kpi', $fresh->area);
        $this->assertTrue((bool) $fresh->is_visible);

        $audit = XControlAudit::query()->where('control_area', 'studio_widget')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('layout_updated', $audit->action);
        $this->assertSame('Pin the layout tile into the KPI row', $audit->reason);

        // A widget from ANOTHER company in the payload → refused wholesale,
        // no partial write.
        $otherCompany = Company::create(['code' => 'UIT2', 'name' => 'Beta Spinning', 'is_active' => true]);
        $foreign = XDashboardWidget::query()->create([
            'company_id' => $otherCompany->id,
            'title' => 'Foreign Tile',
            'body' => 'Body',
            'tone' => 'info',
            'sort_order' => 9,
            'is_active' => true,
            'is_visible' => true,
            'column_span' => 1,
            'area' => 'widget',
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.widgets.layout.update', $this->company), [
                'layout' => [
                    ['id' => $widget->id, 'sort_order' => 77, 'is_visible' => '1', 'column_span' => 1, 'area' => 'widget'],
                    ['id' => $foreign->id, 'sort_order' => 1, 'is_visible' => '1', 'column_span' => 1, 'area' => 'widget'],
                ],
                'reason' => 'Should not partially apply',
            ])
            ->assertSessionHasErrors('layout');

        $this->assertSame(1, (int) $widget->fresh()->sort_order);
        $this->assertSame(9, (int) $foreign->fresh()->sort_order);
    }

    public function test_theme_and_layout_routes_are_super_admin_only(): void
    {
        $payload = $this->validThemePayload();

        $this->actingAs($this->admin)
            ->get(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'theme']))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->put(route('superadmin.studio.theme.update', $this->company), $payload)
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->put(route('superadmin.studio.widgets.layout.update', $this->company), [
                'layout' => [['id' => 1, 'sort_order' => 1, 'is_visible' => '1', 'column_span' => 1, 'area' => 'widget']],
                'reason' => 'Nope',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('x_ui_themes', 0);
    }

    public function test_erp_date_and_erp_number_are_render_time_only_formatters(): void
    {
        $theme = $this->makeTheme([
            'date_format' => 'Y-m-d',
            'number_format' => '1.234,56',
        ]);

        // Theme-driven formats (single-company fallback supplies the theme).
        $this->assertSame('2026-03-05', erp_date('2026-03-05'));
        $this->assertSame('05/03/2026', erp_date('2026-03-05', 'd/m/Y'));
        // Unparseable input is echoed verbatim instead of crashing a screen.
        $this->assertSame('not-a-date', erp_date('not-a-date'));
        $this->assertSame('—', erp_date(null));

        $this->assertSame('1.234,50', erp_number(1234.5));
        $this->assertSame('1,235', erp_number(1234.56, 0, '1,234.56'));
        $this->assertSame('1 234,50', erp_number(1234.5, 2, '1 234,56'));
        // Non-numeric input passes through untouched.
        $this->assertSame('N/A', erp_number('N/A'));

        // PRESENTATION ONLY — the stored bundle (and every stored value)
        // is byte-identical after rendering.
        $this->assertSame('Y-m-d', $theme->fresh()->date_format);
        $this->assertSame('1.234,56', $theme->fresh()->number_format);
    }

    public function test_multi_company_install_stays_neutral_without_a_request_scope(): void
    {
        $this->makeTheme(['theme_preset' => 'soft']);

        // Two companies + no request scope → no theme is assumed (defaults),
        // so nothing is branded by accident.
        Company::create(['code' => 'UIT2', 'name' => 'Beta Spinning', 'is_active' => true]);

        $bundle = erp_theme();
        $this->assertFalse($bundle['exists']);
        $this->assertSame('default', $bundle['theme_preset']);
    }
}
