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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 18 — one printable document design per company per doc scope.
 * Quantity-only by design: no price / tax amount / ledger columns ever.
 */
class XDocumentTemplate extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const DOC_TYPES = [
        'all' => 'All documents',
        'grn_receipt' => 'GRN Receipt',
        'dispatch_bill' => 'Dispatch Bill / Challan',
        'purchase_slip' => 'Purchase Order Slip',
        'production_jobcard' => 'Production Job Card',
    ];

    public const PRESETS = [
        'classic_a4' => 'Classic A4 Challan',
        'modern_minimal_saas' => 'Modern Minimal SaaS',
        'thermal_80mm' => 'Compact 80mm Thermal',
        'detailed_traceability' => 'Detailed Audit & Traceability',
    ];

    public const PAPER_SIZES = ['A4', 'A5', '80mm'];

    protected $table = 'x_document_templates';

    protected $fillable = [
        'company_id',
        'doc_type',
        'template_preset',
        'paper_size',
        'accent_color',
        'show_qr_barcode',
        'show_signature_box',
        'show_batch_lot',
        'show_gst_header_fields',
        'header_note',
        'footer_terms',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'show_qr_barcode' => 'boolean',
            'show_signature_box' => 'boolean',
            'show_batch_lot' => 'boolean',
            'show_gst_header_fields' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
