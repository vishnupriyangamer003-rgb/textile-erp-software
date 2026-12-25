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
use App\Http\Controllers\SuperAdmin\Concerns\RedirectsToStudioTab;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XCompanyPlan;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XRetentionSetting;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\SuperAdmin\XUiTheme;
use App\Services\TrashService;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminControlService;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\UsageMeterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ControlPlaneController extends Controller
{
    use RedirectsToStudioTab;

    public function __construct(
        private readonly SuperAdminControlResolver $resolver,
        private readonly SuperAdminControlService $service,
        private readonly TrashService $trashService,
        private readonly CompanyUserControlService $userControlService,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $modeFilter = trim((string) $request->query('business_mode', ''));
        $statusFilter = trim((string) $request->query('operational_status', ''));
        $branchId = $request->integer('branch_id') ?: null;

        $companies = Company::query()
            ->with(['branches' => fn ($q) => $q->orderBy('code')])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhereHas('branches', fn ($b) => $b
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->when($branchId !== null, fn ($query) => $query->whereHas('branches', fn ($b) => $b->where('id', $branchId)))
            ->orderBy('name')
            ->get()
            ->map(function (Company $company): array {
                $controls = $this->resolver->forCompany($company->id);
                $enabledCount = collect($controls['modules'])->where('is_enabled', true)->count();
                $totalModules = count($controls['modules']);

                return [
                    'company' => $company,
                    'controls' => $controls,
                    'enabled_modules' => $enabledCount,
                    'total_modules' => $totalModules,
                ];
            })
            ->filter(function (array $row) use ($modeFilter, $statusFilter): bool {
                if ($modeFilter !== '' && $row['controls']['business_mode'] !== $modeFilter) {
                    return false;
                }
                if ($statusFilter !== '' && $row['controls']['operational_status'] !== $statusFilter) {
                    return false;
                }

                return true;
            })
            ->values();

        $allBranches = Branch::query()
            ->with('company:id,code,name')
            ->orderBy('code')
            ->get(['id', 'company_id', 'code', 'name']);

        return view('superadmin.index', [
            'companies' => $companies,
            'allBranches' => $allBranches,
            'businessModes' => config('superadmin.business_modes', []),
            'statuses' => config('superadmin.operational_statuses', []),
            'plans' => XSubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'themePresets' => XUiTheme::PRESETS,
            'filters' => [
                'q' => $search,
                'business_mode' => $modeFilter,
                'operational_status' => $statusFilter,
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function show(Company $company): View
    {
        $controls = $this->resolver->forCompany($company->id);
        $audits = XControlAudit::query()
            ->where('company_id', $company->id)
            ->with('actor')
            ->latest('id')
            ->limit(25)
            ->get();

        return view('superadmin.show', [
            'company' => $company,
            'controls' => $controls,
            'audits' => $audits,
            'businessModes' => config('superadmin.business_modes', []),
            'statuses' => config('superadmin.operational_statuses', []),
            'plans' => XSubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'themePresets' => XUiTheme::PRESETS,
            'toggleableModules' => config('superadmin.toggleable_modules', []),
            'retentionDays' => $this->trashService->retentionDays($company->id),
            'trashBackups' => $this->trashService->listBackups($company->id),
            'connection' => XCompanyConnection::query()->where('company_id', $company->id)->first(),
            'connectionName' => XCompanyConnection::nameFor((int) $company->id),
            'loginSummary' => $this->userControlService->summary($company),
            // Phase 26.4 — card 7 (defaults when the company has no row yet).
            'loginPolicy' => $this->resolver->loginPolicy($company->id),
            // Phase 28.4 — card 8.
            'plans' => XSubscriptionPlan::query()->orderBy('sort_order')->orderBy('name')->get(),
            'companyPlan' => XCompanyPlan::query()->with('plan')->where('company_id', $company->id)->first(),
            'planSummary' => $this->resolver->plan($company->id),
            'usage' => app(UsageMeterService::class)->snapshot($company->id, $controls['limits']),
            'planModules' => config('superadmin.toggleable_modules', []),
            'planLimitKeys' => XSubscriptionPlan::LIMIT_KEYS,
        ]);
    }

    public function updateProfile(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'business_mode' => ['required', 'string', Rule::in(XBusinessProfile::MODES)],
            'operational_status' => ['required', 'string', Rule::in(XBusinessProfile::STATUSES)],
            'allow_crud' => ['sometimes', 'boolean'],
            'min_bulk_order_qty' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->service->updateBusinessProfile(
                $company,
                [
                    'business_mode' => $validated['business_mode'],
                    'operational_status' => $validated['operational_status'],
                    // Absent = keep it on (safe default); the form always posts
                    // a hidden 0 so an unchecked box really switches CRUD off.
                    'allow_crud' => $request->boolean('allow_crud', true),
                    'min_bulk_order_qty' => $validated['min_bulk_order_qty'] ?? null,
                    'require_pack_only_dispatch' => $request->boolean('require_pack_only_dispatch'),
                    'require_partner_approval' => $request->boolean('require_partner_approval'),
                    'notes' => $validated['notes'] ?? null,
                ],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Business profile updated for {$company->name}.");
    }

    public function updateModules(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $toggles = [];
        $enabledKeys = (array) $request->input('modules', []);
        $reasons = (array) $request->input('disabled_reasons', []);

        foreach (array_keys(config('superadmin.toggleable_modules', [])) as $key) {
            $toggles[$key] = [
                'is_enabled' => in_array($key, $enabledKeys, true) || ! empty($enabledKeys[$key]),
                'disabled_reason' => isset($reasons[$key]) ? trim((string) $reasons[$key]) : null,
            ];
        }

        try {
            $this->service->updateModuleToggles(
                $company,
                $toggles,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Module controls updated for {$company->name}.");
    }

    public function updateLimits(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'max_users' => ['nullable', 'integer', 'min:0'],
            'max_branches' => ['nullable', 'integer', 'min:0'],
            'max_godowns' => ['nullable', 'integer', 'min:0'],
            'max_products' => ['nullable', 'integer', 'min:0'],
            'max_attachment_mb' => ['nullable', 'integer', 'min:1'],
            'max_daily_orders' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->service->updateTenantLimits(
                $company,
                $validated + ['allow_negative_stock_exception' => $request->boolean('allow_negative_stock_exception')],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Tenant limits updated for {$company->name}.");
    }

    public function updateRules(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'max_wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'formula_precision' => ['nullable', 'integer', 'min:0', 'max:6'],
            'po_prefix' => ['nullable', 'string', 'max:16'],
            'mo_prefix' => ['nullable', 'string', 'max:16'],
            'so_prefix' => ['nullable', 'string', 'max:16'],
            'approval_qty_threshold' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->service->updateRuleOverrides(
                $company,
                $validated + [
                    'require_qc_before_issue' => $request->boolean('require_qc_before_issue'),
                    'strict_reservation_before_dispatch' => $request->boolean('strict_reservation_before_dispatch'),
                ],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Formal rule overrides updated for {$company->name}.");
    }

    public function updateRetention(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'trash_days' => [
                'required',
                'integer',
                'min:'.XRetentionSetting::MIN_TRASH_DAYS,
                'max:'.XRetentionSetting::MAX_TRASH_DAYS,
            ],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->trashService->updateRetentionDays(
                $company,
                (int) $validated['trash_days'],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Trash retention set to {$validated['trash_days']} days for {$company->name}.");
    }

    public function downloadTrashBackup(Request $request, Company $company): StreamedResponse
    {
        $relative = ltrim((string) $request->query('file', ''), '/');
        $prefix = TrashService::BACKUP_ROOT."/{$company->id}/";
        $fullPath = $prefix.$relative;

        abort_if(
            $relative === '' || str_contains($relative, '..') || ! str_ends_with($relative, '.json'),
            404,
            'Backup file not found.'
        );

        $disk = Storage::disk(TrashService::BACKUP_DISK);
        abort_unless($disk->exists($fullPath), 404, 'Backup file not found.');

        return $disk->download($fullPath, basename($fullPath), [
            'Content-Type' => 'application/json',
        ]);
    }
}
