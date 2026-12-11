<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Services\TrashService;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use App\Support\SuperAdmin\SuperAdminStudioService;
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
        'templates',
        'users',
        'database',
    ];

    public function __construct(
        private readonly SuperAdminStudioResolver $resolver,
        private readonly SuperAdminStudioService $service,
        private readonly SuperAdminControlResolver $controlResolver,
        private readonly TrashService $trashService,
        private readonly CompanyUserControlService $userControlService,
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

        return view('superadmin.studio', [
            'company' => $company,
            'allCompanies' => $allCompanies,
            'activeTab' => $activeTab,
            'studio' => $studio,
            'controls' => $controls,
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
}
