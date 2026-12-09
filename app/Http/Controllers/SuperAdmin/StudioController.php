<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use App\Support\SuperAdmin\SuperAdminStudioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudioController extends Controller
{
    public function __construct(
        private readonly SuperAdminStudioResolver $resolver,
        private readonly SuperAdminStudioService $service,
    ) {}

    public function show(Company $company): View
    {
        $studio = $this->resolver->forCompany($company->id);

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
            ->whereIn('control_area', ['studio_branding', 'studio_menu', 'studio_field', 'studio_widget'])
            ->latest('id')
            ->limit(25)
            ->get();

        return view('superadmin.studio', [
            'company' => $company,
            'studio' => $studio,
            'menus' => $menus,
            'fields' => $fields,
            'widgets' => $widgets,
            'audits' => $audits,
            'entityTypes' => XCustomField::ENTITIES,
            'fieldTypes' => XCustomField::TYPES,
            'widgetTones' => XDashboardWidget::TONES,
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

        return back()->with('status', 'Tenant branding updated.');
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

        return back()->with('status', 'Custom menu item added.');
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

        return back()->with('status', 'Custom menu item removed.');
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

        return back()->with('status', 'Custom field added.');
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

        return back()->with('status', 'Custom field removed.');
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

        return back()->with('status', 'Dashboard widget added.');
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

        return back()->with('status', 'Dashboard widget removed.');
    }
}
