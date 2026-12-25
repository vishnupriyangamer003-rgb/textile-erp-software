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
use App\Models\SuperAdmin\XUiTheme;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminUiThemeResolver;
use App\Support\SuperAdmin\SuperAdminUiThemeService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 32 — Super-Admin Custom Full Theme Design System.
 */
class UiDesignStyleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $superAdmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create([
            'code' => 'STYLE1',
            'name' => 'Design Style Mills',
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->forceFill(['company_id' => $this->company->id])->save();
        $this->superAdmin->assignRole('super-admin');

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['company_id' => $this->company->id])->save();
        $this->admin->assignRole('admin');
    }

    public function test_unthemed_company_defaults_to_default_design_style_in_app_and_guest_layouts(): void
    {
        $resolver = app(SuperAdminUiThemeResolver::class);
        $this->assertSame('default', $resolver->defaults()['design_style']);
        $this->assertSame('default', $resolver->forCompany($this->company->id)['design_style']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('data-design-style="default"', false);

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-design-style="default"', false);
    }

    public function test_super_admin_can_apply_all_five_design_styles_and_renders_them_globally(): void
    {
        foreach (XUiTheme::DESIGN_STYLES as $style) {
            $response = $this->actingAs($this->superAdmin)
                ->put(route('superadmin.studio.theme.update', $this->company), [
                    'theme_preset' => 'default',
                    'design_style' => $style,
                    'density' => 'comfortable',
                    'default_theme' => 'light',
                    'locale' => 'en',
                    'date_format' => 'd M Y',
                    'number_format' => '1,234.56',
                    'reason' => "Switch design style to {$style}",
                ]);

            $response->assertRedirect();
            $response->assertSessionHasNoErrors();

            $this->assertDatabaseHas('x_ui_themes', [
                'company_id' => $this->company->id,
                'design_style' => $style,
            ]);

            $this->actingAs($this->admin)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee("data-design-style=\"{$style}\"", false);
        }

        $this->assertGreaterThanOrEqual(
            count(XUiTheme::DESIGN_STYLES),
            XControlAudit::query()->where('company_id', $this->company->id)->where('control_area', 'ui_theme')->count(),
        );
    }

    public function test_guest_login_renders_company_design_style_for_single_company(): void
    {
        app(SuperAdminUiThemeService::class)->upsert(
            $this->company,
            ['theme_preset' => 'soft', 'design_style' => 'claymorphism'],
            $this->superAdmin,
            'Apply Claymorphism for login',
        );

        $this->get('/login')
            ->assertOk()
            ->assertSee('data-design-style="claymorphism"', false);
    }

    public function test_invalid_design_style_or_blank_reason_is_rejected_and_non_super_admin_is_forbidden(): void
    {
        $this->actingAs($this->admin)
            ->put(route('superadmin.studio.theme.update', $this->company), [
                'theme_preset' => 'default',
                'design_style' => 'flat',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'reason' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), [
                'theme_preset' => 'default',
                'design_style' => 'brutalist_invalid',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'reason' => 'Invalid style test',
            ])
            ->assertSessionHasErrors('design_style');

        $this->expectException(SuperAdminException::class);
        app(SuperAdminUiThemeService::class)->upsert(
            $this->company,
            ['design_style' => 'invalid_style'],
            $this->superAdmin,
            'Should fail enum guard',
        );
    }

    public function test_design_styles_are_isolated_per_company_and_studio_tab_lists_all_five(): void
    {
        $otherCompany = Company::create([
            'code' => 'STYLE2',
            'name' => 'Second Mill',
            'is_active' => true,
        ]);

        $otherAdmin = User::factory()->create();
        $otherAdmin->forceFill(['company_id' => $otherCompany->id])->save();
        $otherAdmin->assignRole('admin');

        app(SuperAdminUiThemeService::class)->upsert(
            $this->company,
            ['design_style' => 'dimensional'],
            $this->superAdmin,
            'Apply dimensional only to company 1',
        );

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-design-style="dimensional"', false);

        $this->actingAs($otherAdmin)
            ->withSession(['current_company_id' => $otherCompany->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-design-style="default"', false);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'theme']))
            ->assertOk()
            ->assertSee('Default Current')
            ->assertSee('Flat Design')
            ->assertSee('Claymorphism')
            ->assertSee('Soft UI Evolution')
            ->assertSee('Dimensional Layering')
            ->assertSee('theme-customize-modal')
            ->assertSee('theme-customize-modal-dialog')
            ->assertSee('studio-tab-bar')
            ->assertSee('studio-tab-active')
            ->assertSee('assets/themes/default.jpg')
            ->assertSee('assets/themes/flat.jpg')
            ->assertSee('assets/themes/claymorphism.jpg')
            ->assertSee('assets/themes/soft_ui.jpg')
            ->assertSee('assets/themes/dimensional.jpg');

        foreach (config('superadmin.ui_design_styles', []) as $styleMeta) {
            $this->assertFileExists(public_path($styleMeta['preview_image']));
        }
    }

    public function test_full_shell_hooks_brand_preset_vars_and_superadmin_pages_render_cleanly(): void
    {
        app(SuperAdminUiThemeService::class)->upsert(
            $this->company,
            ['theme_preset' => 'soft', 'design_style' => 'claymorphism'],
            $this->superAdmin,
            'Verify full shell + soft preset',
        );

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-design-style="claymorphism"', false)
            ->assertSee('--brand-primary: #7c3aed', false)
            ->assertSee('--brand-accent: #0891b2', false)
            ->assertSee('id="erp-sidebar"', false)
            ->assertSee('id="erp-topbar"', false)
            ->assertSee('id="erp-form-modal-dialog"', false);

        $superAdminRoutes = [
            route('superadmin.index'),
            route('superadmin.show', $this->company),
            route('superadmin.studio.show', $this->company),
            route('superadmin.activity'),
            route('superadmin.system-status'),
        ];

        foreach ($superAdminRoutes as $url) {
            $this->actingAs($this->superAdmin)->get($url)->assertOk();
            $this->actingAs($this->admin)->get($url)->assertForbidden();
        }
    }

    public function test_per_theme_css_and_js_bundles_exist_in_manifest_and_load_conditionally(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        /** @var array<string, array{file: string}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        foreach (XUiTheme::DESIGN_STYLES as $style) {
            $this->assertArrayHasKey("resources/css/themes/{$style}.css", $manifest);
            $this->assertArrayHasKey("resources/js/themes/{$style}.js", $manifest);
        }

        // Unthemed company must NOT load any per-theme CSS/JS bundle.
        $unthemedHtml = $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString($manifest['resources/css/themes/flat.css']['file'], (string) $unthemedHtml);

        // Selecting 'flat' loads flat CSS + flat JS in both /dashboard and /login.
        app(SuperAdminUiThemeService::class)->upsert(
            $this->company,
            ['design_style' => 'flat'],
            $this->superAdmin,
            'Load flat theme bundle',
        );

        $flatCss = $manifest['resources/css/themes/flat.css']['file'];
        $flatJs = $manifest['resources/js/themes/flat.js']['file'];

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($flatCss, false)
            ->assertSee($flatJs, false);

        $this->get('/login')
            ->assertOk()
            ->assertSee($flatCss, false)
            ->assertSee($flatJs, false);
    }

    public function test_super_admin_can_configure_single_and_gradient_root_colors(): void
    {
        // Single custom color mode
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), [
                'theme_preset' => 'default',
                'design_style' => 'flat',
                'color_mode' => 'single',
                'custom_primary_color' => '#e11d48',
                'custom_accent_color' => '#0ea5e9',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'reason' => 'Apply single rose custom color',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('--brand-primary: #e11d48;', false)
            ->assertSee('--brand-accent: #0ea5e9;', false)
            ->assertDontSee('--brand-gradient:', false);

        // Gradient custom color mode
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), [
                'theme_preset' => 'default',
                'design_style' => 'claymorphism',
                'color_mode' => 'gradient',
                'gradient_from' => '#7c3aed',
                'gradient_to' => '#06b6d4',
                'gradient_angle' => '45deg',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'reason' => 'Apply violet-to-cyan gradient',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('--brand-primary: #7c3aed;', false)
            ->assertSee('--brand-accent: #06b6d4;', false)
            ->assertSee('--brand-gradient: linear-gradient(45deg, #7c3aed, #06b6d4);', false);

        $this->get('/login')
            ->assertOk()
            ->assertSee('--brand-gradient: linear-gradient(45deg, #7c3aed, #06b6d4);', false);

        // Invalid hex rejected
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.theme.update', $this->company), [
                'theme_preset' => 'default',
                'color_mode' => 'single',
                'custom_primary_color' => 'not-a-hex',
                'density' => 'comfortable',
                'default_theme' => 'light',
                'locale' => 'en',
                'date_format' => 'd M Y',
                'number_format' => '1,234.56',
                'reason' => 'Bad hex test',
            ])
            ->assertSessionHasErrors('custom_primary_color');
    }
}
