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

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Models\SuperAdmin\XUiTheme;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Services\TrashService;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminProductControlService;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use App\Support\SuperAdmin\SuperAdminStudioService;
use App\Support\SuperAdmin\SuperAdminUiThemeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudioController extends Controller
{
    public const TABS = [
        'overview',
        'modules',
        'branding',
        'menus',
        'products',
        'templates',
        'users',
        'database',
        'theme',
    ];

    public function __construct(
        private readonly SuperAdminStudioResolver $resolver,
        private readonly SuperAdminStudioService $service,
        private readonly SuperAdminControlResolver $controlResolver,
        private readonly TrashService $trashService,
        private readonly CompanyUserControlService $userControlService,
        private readonly SuperAdminUiThemeService $uiThemeService,
        private readonly SuperAdminProductControlService $productControlService,
    ) {}

    public function show(Request $request, Company $company): View
    {
        $requestedTab = (string) $request->query('tab', 'overview');
        $activeTab = in_array($requestedTab, self::TABS, true) ? $requestedTab : 'overview';

        $studio = $this->resolver->forCompany($company->id);
        $controls = $this->controlResolver->forCompany($company->id);

        $menus = XCustomMenu::query()
            ->where('company_id', $company->id)
            ->orderBy('group_label')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $fields = XCustomField::query()
            ->where('company_id', $company->id)
            ->orderBy('entity_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $widgets = XDashboardWidget::query()
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $audits = XControlAudit::query()
            ->where('company_id', $company->id)
            ->with('actor')
            ->latest('id')
            ->limit(25)
            ->get();

        $templates = XDocumentTemplate::query()
            ->where('company_id', $company->id)
            ->orderBy('doc_type')
            ->get()
            ->keyBy('doc_type');

        $companyUsers = User::query()
            ->where('company_id', $company->id)
            ->with('roles')
            ->orderBy('name')
            ->get();

        $userControls = XUserControl::query()
            ->whereIn('user_id', $companyUsers->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $allCompanies = Company::query()->orderBy('name')->get(['id', 'code', 'name']);

        // Phase 29.4 — "Theme & Dashboard Layout" panel data.
        $uiTheme = XUiTheme::query()->where('company_id', $company->id)->first();
        $uiThemePresets = config('superadmin.ui_theme_presets', []);
        $uiDesignStyles = config('superadmin.ui_design_styles', []);

        $productControls = $this->controlResolver->productControlsFor($company->id);
        $companyProducts = Product::query()
            ->where('company_id', $company->id)
            ->with(['productType', 'category'])
            ->orderBy('name')
            ->get();
        $productTypes = ProductType::query()->where('company_id', $company->id)->orderBy('name')->get();
        $categories = Category::query()->where('company_id', $company->id)->orderBy('name')->get();

        return view('superadmin.studio', [
            'company' => $company,
            'allCompanies' => $allCompanies,
            'activeTab' => $activeTab,
            'studio' => $studio,
            'controls' => $controls,
            'productControls' => $productControls,
            'companyProducts' => $companyProducts,
            'productTypes' => $productTypes,
            'categories' => $categories,
            'menus' => $menus,
            'fields' => $fields,
            'widgets' => $widgets,
            'audits' => $audits,
            'entityTypes' => XCustomField::ENTITIES,
            'fieldTypes' => XCustomField::TYPES,
            'widgetTones' => XDashboardWidget::TONES,
            'businessModes' => config('superadmin.business_modes', []),
            'statuses' => config('superadmin.operational_statuses', []),
            'toggleableModules' => config('superadmin.toggleable_modules', []),
            'retentionDays' => $this->trashService->retentionDays($company->id),
            'trashBackups' => $this->trashService->listBackups($company->id),
            'connection' => XCompanyConnection::query()->where('company_id', $company->id)->first(),
            'connectionName' => XCompanyConnection::nameFor((int) $company->id),
            'templates' => $templates,
            'docTypes' => XDocumentTemplate::DOC_TYPES,
            'presets' => XDocumentTemplate::PRESETS,
            'paperSizes' => XDocumentTemplate::PAPER_SIZES,
            'templateAudits' => $audits->where('control_area', 'document_template')->take(15),
            'users' => $companyUsers,
            'userControls' => $userControls,
            'roles' => CompanyUserControlService::ASSIGNABLE_ROLES,
            'loginSummary' => $this->userControlService->summary($company),
            'tempPassword' => Str::password(18),
            'uiTheme' => $uiTheme,
            'uiThemePresets' => $uiThemePresets,
            'uiThemePresetsJson' => json_encode($uiThemePresets),
            'uiDesignStyles' => $uiDesignStyles,
            'widgetAreas' => XDashboardWidget::AREAS,
        ]);
    }

    public function updateBranding(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'display_name' => ['nullable', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->upsertBranding(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'branding'])
            ->with('status', 'Tenant branding updated.');
    }

    public function storeMenu(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'group_label' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:64'],
            'icon' => ['nullable', 'string', 'max:32'],
            'target_url' => ['required', 'string', 'max:255'],
            'required_permission' => ['nullable', 'string', 'max:64'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->createMenu(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['target_url' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'menus'])
            ->with('status', 'Custom menu item added.');
    }

    public function destroyMenu(Request $request, Company $company, XCustomMenu $menu): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->deleteMenu(
                $company,
                $menu,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'menus'])
            ->with('status', 'Custom menu item removed.');
    }

    public function storeField(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', Rule::in(array_keys(XCustomField::ENTITIES))],
            'field_key' => ['required', 'string', 'max:48'],
            'field_label' => ['required', 'string', 'max:80'],
            'field_type' => ['required', Rule::in(XCustomField::TYPES)],
            'options_text' => ['nullable', 'string', 'max:500'],
            'is_required' => ['nullable', 'boolean'],
            'show_in_table' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->createField(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['field_key' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'menus'])
            ->with('status', 'Custom field added.');
    }

    public function destroyField(Request $request, Company $company, XCustomField $field): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->deleteField(
                $company,
                $field,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'menus'])
            ->with('status', 'Custom field removed.');
    }

    public function storeWidget(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:500'],
            'tone' => ['required', Rule::in(XDashboardWidget::TONES)],
            'link_label' => ['nullable', 'string', 'max:40'],
            'link_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->createWidget(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['link_url' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'branding'])
            ->with('status', 'Dashboard widget added.');
    }

    public function destroyWidget(Request $request, Company $company, XDashboardWidget $widget): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->deleteWidget(
                $company,
                $widget,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'branding'])
            ->with('status', 'Dashboard widget removed.');
    }

    /**
     * Phase 29.3/29.4 — save the company presentation bundle (theme preset,
     * density, light/dark default, branded sign-in copy/images, locale and
     * date/number formats). Optional image uploads are validated by the
     * service (image MIME subset, ≤ 2 MB) and stored under
     * `branding/{companyId}/…`; clear_* checkboxes remove a stored image.
     */
    public function updateTheme(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'theme_preset' => ['required', Rule::in(XUiTheme::PRESETS)],
            'design_style' => ['nullable', 'string', Rule::in(XUiTheme::DESIGN_STYLES)],
            'color_mode' => ['nullable', 'string', Rule::in(XUiTheme::COLOR_MODES)],
            'custom_primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'custom_accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'gradient_from' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'gradient_to' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'gradient_angle' => ['nullable', 'string', Rule::in(XUiTheme::GRADIENT_ANGLES)],
            'density' => ['required', Rule::in(XUiTheme::DENSITIES)],
            'default_theme' => ['required', Rule::in(XUiTheme::DEFAULT_THEMES)],
            'sidebar_collapsed_default' => ['nullable', 'boolean'],
            'login_headline' => ['nullable', 'string', 'max:120'],
            'login_subtext' => ['nullable', 'string', 'max:240'],
            'locale' => ['required', Rule::in(XUiTheme::LOCALES)],
            'date_format' => ['required', Rule::in(XUiTheme::DATE_FORMATS)],
            'number_format' => ['required', Rule::in(XUiTheme::NUMBER_FORMATS)],
            'login_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'login_background' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'clear_logo' => ['nullable', 'boolean'],
            'clear_background' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $data = $validated;
        // Checkbox semantics: absent = unchecked = false (never "keep old").
        $data['sidebar_collapsed_default'] = ! empty($validated['sidebar_collapsed_default']);
        if (! empty($data['clear_logo'])) {
            $data['login_logo_path'] = '';
        }
        if (! empty($data['clear_background'])) {
            $data['login_background_path'] = '';
        }
        unset($data['login_logo'], $data['login_background'], $data['clear_logo'], $data['clear_background']);

        try {
            $this->uiThemeService->upsert(
                $company,
                $data,
                $request->user(),
                $validated['reason'],
                $request->ip(),
                $request->file('login_logo'),
                $request->file('login_background'),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'theme'])
            ->with('status', 'Theme & sign-in branding updated.');
    }

    /**
     * Phase 29.4 — dashboard layout builder: reorder, hide/show, resize and
     * move tiles between the KPI row and the widget grid in one audited write.
     */
    public function updateWidgetLayout(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'layout' => ['required', 'array', 'min:1'],
            'layout.*.id' => ['required', 'integer'],
            'layout.*.sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'layout.*.is_visible' => ['nullable', 'boolean'],
            'layout.*.column_span' => ['required', 'integer', 'min:1', 'max:3'],
            'layout.*.area' => ['required', Rule::in(XDashboardWidget::AREAS)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $rows = collect($validated['layout'])->map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'sort_order' => (int) $row['sort_order'],
            'is_visible' => ! empty($row['is_visible']),
            'column_span' => (int) $row['column_span'],
            'area' => (string) $row['area'],
        ])->all();

        try {
            $this->service->updateWidgetLayout(
                $company,
                $rows,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['layout' => $e->getMessage()])->withInput();
        }

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'theme'])
            ->with('status', 'Dashboard layout updated.');
    }

    public function updateProductControls(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'allow_company_create' => ['nullable', 'boolean'],
            'allow_company_edit' => ['nullable', 'boolean'],
            'allow_company_delete' => ['nullable', 'boolean'],
            'allow_custom_products' => ['nullable', 'boolean'],
            'require_barcode' => ['nullable', 'boolean'],
            'require_category' => ['nullable', 'boolean'],
            'sku_prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]*$/'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->productControlService->updateControls(
            $company,
            $validated,
            $request->user(),
            $validated['reason'],
        );

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'products'])
            ->with('status', 'Product catalog controls updated.');
    }

    public function storeCustomProduct(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'product_type_id' => [
                'required', 'integer',
                Rule::exists('product_types', 'id')->where('company_id', $company->id),
            ],
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where('company_id', $company->id),
            ],
            'code' => [
                'required', 'string', 'max:64',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('products', 'code')->where('company_id', $company->id),
            ],
            'barcode' => [
                'nullable', 'string', 'max:64',
                Rule::unique('products', 'barcode')->where('company_id', $company->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $product = $this->productControlService->createCustomProduct(
            $company,
            $validated,
            (array) $request->input('custom_fields', []),
            $request->user(),
            $validated['reason'],
        );

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'products'])
            ->with('status', 'Custom product "'.$product->name.'" created for '.$company->name.'.');
    }

    public function toggleCompanyProduct(Request $request, Company $company, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $updated = $this->productControlService->toggleProductStatus(
            $company,
            $product,
            $request->user(),
            $validated['reason'],
        );

        return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => 'products'])
            ->with('status', 'Product "'.$updated->name.'" is now '.($updated->is_active ? 'Active' : 'Inactive').'.');
    }
}
