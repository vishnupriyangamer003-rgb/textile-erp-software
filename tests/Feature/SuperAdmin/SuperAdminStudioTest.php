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
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomFieldValue;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperAdminStudioTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $companyAdminA;

    private User $companyAdminB;

    private User $operatorA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->companyB = Company::create(['name' => 'Beta Spinning', 'code' => 'BET']);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->companyAdminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->companyAdminA->assignRole('admin');

        $this->companyAdminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->companyAdminB->assignRole('admin');

        $this->operatorA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->operatorA->assignRole('operator');
    }

    public function test_studio_tables_exist_and_non_super_admin_receives_403(): void
    {
        foreach ([
            'x_custom_menus',
            'x_tenant_branding',
            'x_custom_fields',
            'x_custom_field_values',
            'x_dashboard_widgets',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }

        $this->actingAs($this->companyAdminA)
            ->get(route('superadmin.studio.show', $this->companyA))
            ->assertForbidden();

        $this->actingAs($this->operatorA)
            ->put(route('superadmin.studio.branding.update', $this->companyA), [
                'display_name' => 'Hijacked ERP',
                'reason' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->actingAs($this->companyAdminA)
            ->post(route('superadmin.studio.menus.store', $this->companyA), [
                'group_label' => 'Custom',
                'label' => 'Shortcut',
                'target_url' => '/dashboard',
                'reason' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.studio.show', $this->companyA))
            ->assertOk()
            ->assertSee('Software Studio');
    }

    public function test_unsafe_urls_are_blocked_on_menus_and_widgets(): void
    {
        $this->actingAs($this->superAdmin)
            ->from(route('superadmin.studio.show', $this->companyA))
            ->post(route('superadmin.studio.menus.store', $this->companyA), [
                'group_label' => 'Custom',
                'label' => 'XSS Link',
                'target_url' => 'javascript:alert(1)',
                'reason' => 'Attempt unsafe URL',
            ])
            ->assertRedirect(route('superadmin.studio.show', $this->companyA))
            ->assertSessionHasErrors('target_url');

        $this->assertSame(0, XCustomMenu::query()->count());

        $this->actingAs($this->superAdmin)
            ->from(route('superadmin.studio.show', $this->companyA))
            ->post(route('superadmin.studio.widgets.store', $this->companyA), [
                'title' => 'Unsafe Widget',
                'body' => 'Should not save',
                'tone' => 'info',
                'link_label' => 'Click',
                'link_url' => 'data:text/html,<script>alert(1)</script>',
                'reason' => 'Attempt unsafe widget URL',
            ])
            ->assertRedirect(route('superadmin.studio.show', $this->companyA))
            ->assertSessionHasErrors('link_url');

        $this->assertSame(0, XDashboardWidget::query()->count());
    }

    public function test_branding_menus_and_widgets_are_scoped_per_company_with_zero_superadmin_leak(): void
    {
        // Configure Company A branding, menu, and widget as Super-Admin
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.branding.update', $this->companyA), [
                'display_name' => 'Sri Lakshmi Mills ERP',
                'tagline' => 'Spinning & Dyeing Division',
                'primary_color' => '#4f46e5',
                'accent_color' => '#0ea5e9',
                'footer_text' => '© 2026 Sri Lakshmi Mills · Internal Portal',
                'reason' => 'Apply white-label branding',
            ])
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.studio.menus.store', $this->companyA), [
                'group_label' => 'Mill Shortcuts',
                'label' => 'Yarn Catalog',
                'icon' => 'tag',
                'target_url' => '/masters/products',
                'required_permission' => 'masters.delete',
                'sort_order' => 5,
                'reason' => 'Add manager shortcut',
            ])
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.studio.widgets.store', $this->companyA), [
                'title' => 'Q4 Cotton Dispatch Cutoff',
                'body' => 'Submit all bale dispatches before 18:00 IST.',
                'tone' => 'warning',
                'link_label' => 'View Products',
                'link_url' => '/masters/products',
                'reason' => 'Pin dispatch announcement',
            ])
            ->assertRedirect();

        // Company A Admin sees branding, menu, and widget — and NEVER sees Super-Admin links
        $this->actingAs($this->companyAdminA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sri Lakshmi Mills ERP')
            ->assertSee('Spinning & Dyeing Division')
            ->assertSee('© 2026 Sri Lakshmi Mills · Internal Portal')
            ->assertSee('--studio-primary: #4f46e5')
            ->assertSee('Mill Shortcuts')
            ->assertSee('Yarn Catalog')
            ->assertSee('Q4 Cotton Dispatch Cutoff')
            ->assertDontSee('Super-Admin Control')
            ->assertDontSee('/superadmin');

        // Operator without masters.manage permission does NOT see the permission-gated menu
        $this->actingAs($this->operatorA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sri Lakshmi Mills ERP')
            ->assertDontSee('Yarn Catalog');

        // Company B Admin sees default branding and zero Company A Studio items
        $this->actingAs($this->companyAdminB)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Sri Lakshmi Mills ERP')
            ->assertDontSee('Yarn Catalog')
            ->assertDontSee('Q4 Cotton Dispatch Cutoff');

        $this->assertGreaterThanOrEqual(
            3,
            XControlAudit::query()
                ->where('company_id', $this->companyA->id)
                ->whereIn('control_area', ['studio_branding', 'studio_menu', 'studio_widget'])
                ->count()
        );
    }

    public function test_custom_fields_render_validate_and_persist_on_products(): void
    {
        $productType = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'FAB',
            'name' => 'Fabric',
            'is_active' => true,
        ]);

        // Super-Admin adds GSM (required number) and Finish (select) to Company A Products
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.studio.fields.store', $this->companyA), [
                'entity_type' => 'products',
                'field_key' => 'gsm_weight',
                'field_label' => 'GSM Weight',
                'field_type' => 'number',
                'is_required' => '1',
                'reason' => 'Track fabric GSM on products',
            ])
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.studio.fields.store', $this->companyA), [
                'entity_type' => 'products',
                'field_key' => 'finish_type',
                'field_label' => 'Finish Type',
                'field_type' => 'select',
                'options_text' => 'Mercerized, Sanforized, Raw',
                'reason' => 'Track finish type on products',
            ])
            ->assertRedirect();

        // Form renders both custom fields for Company A
        $this->actingAs($this->companyAdminA)
            ->get(route('masters.products.create'))
            ->assertOk()
            ->assertSee('GSM Weight')
            ->assertSee('Finish Type')
            ->assertSee('Mercerized');

        // Missing required custom field fails validation cleanly
        $this->actingAs($this->companyAdminA)
            ->from(route('masters.products.create'))
            ->post(route('masters.products.store'), [
                'product_type_id' => $productType->id,
                'code' => 'FAB-100',
                'name' => 'Cotton Twill',
                'is_active' => '1',
                'custom_fields' => [
                    'gsm_weight' => '',
                    'finish_type' => 'Mercerized',
                ],
            ])
            ->assertRedirect(route('masters.products.create'))
            ->assertSessionHasErrors('custom_fields.gsm_weight');

        $this->assertSame(0, Product::query()->where('code', 'FAB-100')->count());

        // Valid custom fields persist on store
        $this->actingAs($this->companyAdminA)
            ->post(route('masters.products.store'), [
                'product_type_id' => $productType->id,
                'code' => 'FAB-100',
                'name' => 'Cotton Twill',
                'is_active' => '1',
                'custom_fields' => [
                    'gsm_weight' => '240',
                    'finish_type' => 'Mercerized',
                ],
            ])
            ->assertRedirect(route('masters.products.index'));

        $product = Product::query()->where('code', 'FAB-100')->firstOrFail();

        $gsmField = XCustomField::query()->where('company_id', $this->companyA->id)->where('field_key', 'gsm_weight')->firstOrFail();
        $this->assertSame(
            '240',
            XCustomFieldValue::query()->where('custom_field_id', $gsmField->id)->where('entity_id', $product->id)->value('value')
        );

        // Edit page pre-fills saved custom values and updates cleanly
        $this->actingAs($this->companyAdminA)
            ->get(route('masters.products.edit', $product))
            ->assertOk()
            ->assertSee('value="240"', false);

        $this->actingAs($this->companyAdminA)
            ->put(route('masters.products.update', $product), [
                'product_type_id' => $productType->id,
                'code' => 'FAB-100',
                'name' => 'Cotton Twill Updated',
                'is_active' => '1',
                'custom_fields' => [
                    'gsm_weight' => '260',
                    'finish_type' => 'Sanforized',
                ],
            ])
            ->assertRedirect(route('masters.products.index'));

        $this->assertSame(
            '260',
            XCustomFieldValue::query()->where('custom_field_id', $gsmField->id)->where('entity_id', $product->id)->value('value')
        );
    }
}
