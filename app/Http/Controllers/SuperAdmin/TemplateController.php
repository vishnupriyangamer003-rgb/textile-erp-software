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
use App\Models\Company;
use App\Models\Dispatch;
use App\Models\GoodsReceipt;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Phase 18 — Super-Admin printable document customizer.
 *
 * Split-screen builder: controls on the left, a live WYSIWYG iframe preview on
 * the right that renders the REAL print views (same stylesheet, same markup the
 * printer gets) so a preset switch is exactly what comes out on paper.
 */
class TemplateController extends Controller
{
    use RedirectsToStudioTab;

    public function __construct(
        private readonly SuperAdminDocumentTemplateResolver $resolver,
        private readonly SuperAdminDocumentTemplateService $service,
    ) {}

    public function show(Company $company): View
    {
        $templates = XDocumentTemplate::query()
            ->where('company_id', $company->id)
            ->orderBy('doc_type')
            ->get()
            ->keyBy('doc_type');

        $audits = XControlAudit::query()
            ->where('company_id', $company->id)
            ->where('control_area', 'document_template')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('superadmin.templates', [
            'company' => $company,
            'templates' => $templates,
            'audits' => $audits,
            'docTypes' => XDocumentTemplate::DOC_TYPES,
            'presets' => XDocumentTemplate::PRESETS,
            'paperSizes' => XDocumentTemplate::PAPER_SIZES,
        ]);
    }

    /**
     * Live preview: resolves the REQUESTED (possibly unsaved) settings and
     * renders the real print view for the newest document of that type in the
     * company — falling back to a sample sheet when the company has none yet.
     */
    public function preview(Request $request, Company $company): View
    {
        $validated = $request->validate([
            'doc_type' => ['required', Rule::in(array_keys(XDocumentTemplate::DOC_TYPES))],
            // Preview-only inputs are sanitized, not rejected: an unknown
            // preset/colour must fall back to defaults, never break the iframe.
            'template_preset' => ['nullable', 'string', 'max:40'],
            'paper_size' => ['nullable', 'string', 'max:10'],
            'accent_color' => ['nullable', 'string', 'max:16'],
            'show_qr_barcode' => ['nullable'],
            'show_signature_box' => ['nullable'],
            'show_batch_lot' => ['nullable'],
            'show_gst_header_fields' => ['nullable'],
        ]);

        $docType = $validated['doc_type'];

        // Start from the SAVED template, then layer the unsaved form state on top.
        $tpl = $this->resolver->forCompany($company->id, $docType);
        $accent = $validated['accent_color'] ?? null;
        $tpl = array_merge($tpl, array_filter([
            'template_preset' => $validated['template_preset'] ?? null,
            'paper_size' => $validated['paper_size'] ?? null,
            'accent_color' => is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/', $accent) === 1 ? $accent : null,
            'show_qr_barcode' => $this->boolParam($request, 'show_qr_barcode'),
            'show_signature_box' => $this->boolParam($request, 'show_signature_box'),
            'show_batch_lot' => $this->boolParam($request, 'show_batch_lot'),
            'show_gst_header_fields' => $this->boolParam($request, 'show_gst_header_fields'),
        ], fn ($v) => $v !== null, ARRAY_FILTER_USE_BOTH));
        $tpl['doc_type'] = $docType;
        $tpl['template_preset'] = in_array($tpl['template_preset'], array_keys(XDocumentTemplate::PRESETS), true)
            ? $tpl['template_preset']
            : 'classic_a4';
        $tpl['paper_size'] = in_array($tpl['paper_size'], XDocumentTemplate::PAPER_SIZES, true)
            ? $tpl['paper_size']
            : 'A4';

        $document = $this->newestDocument($company, $docType);

        if ($document === null) {
            return view('print.preview-sample', ['tpl' => $tpl, 'docType' => $docType]);
        }

        [$view, $key] = match ($docType) {
            'grn_receipt' => ['print.grn-receipt', 'goodsReceipt'],
            'dispatch_bill' => ['print.dispatch-bill', 'dispatch'],
            'purchase_slip' => ['print.purchase-slip', 'purchaseOrder'],
            'production_jobcard' => ['floor.job-card-slip', 'order'],
        };

        return view($view, [$key => $document, 'tpl' => $tpl]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'doc_type' => ['required', Rule::in(array_keys(XDocumentTemplate::DOC_TYPES))],
            'template_preset' => ['required', Rule::in(array_keys(XDocumentTemplate::PRESETS))],
            'paper_size' => ['required', Rule::in(XDocumentTemplate::PAPER_SIZES)],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'show_qr_barcode' => ['nullable', 'boolean'],
            'show_signature_box' => ['nullable', 'boolean'],
            'show_batch_lot' => ['nullable', 'boolean'],
            'show_gst_header_fields' => ['nullable', 'boolean'],
            'header_note' => ['nullable', 'string', 'max:255'],
            'footer_terms' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->upsert(
                $company,
                $validated['doc_type'],
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['reason' => $e->getMessage()])->withInput();
        }

        if ($request->filled('_studio_tab')) {
            return $this->studioOrRoute($request, $company, 'superadmin.templates.show')
                ->with('status', 'Print template saved — every printout now uses it.');
        }

        return back()->with('status', 'Print template saved — every printout now uses it.');
    }

    private function boolParam(Request $request, string $key): ?bool
    {
        return $request->has($key) ? $request->boolean($key) : null;
    }

    /**
     * @return GoodsReceipt|Dispatch|PurchaseOrder|ProductionOrder|null
     */
    private function newestDocument(Company $company, string $docType): mixed
    {
        $companyId = $company->id;

        return match ($docType) {
            'grn_receipt' => GoodsReceipt::query()
                ->where('company_id', $companyId)
                ->with(['supplier', 'purchaseOrder', 'branch', 'receiver', 'poster', 'items.product', 'items.variant', 'items.unit', 'items.stockUnit'])
                ->latest('id')
                ->first(),
            'dispatch_bill' => Dispatch::query()
                ->where('company_id', $companyId)
                ->with(['customer', 'branch', 'salesOrder', 'dispatcher', 'poster', 'items.product', 'items.variant', 'items.unit', 'items.stockUnit', 'items.godown', 'items.location', 'items.inventoryPackage'])
                ->latest('id')
                ->first(),
            'purchase_slip' => PurchaseOrder::query()
                ->where('company_id', $companyId)
                ->with(['supplier', 'branch', 'items.product', 'items.variant', 'items.unit', 'goodsReceipts'])
                ->latest('id')
                ->first(),
            'production_jobcard' => ProductionOrder::query()
                ->where('company_id', $companyId)
                ->with(['product', 'variant', 'stockUnit', 'department', 'route', 'bomVersion.header', 'stages', 'materialRequirements.product', 'materialRequirements.stockUnit'])
                ->latest('id')
                ->first(),
            default => null,
        };
    }
}
