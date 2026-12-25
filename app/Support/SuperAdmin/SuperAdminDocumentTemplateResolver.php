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

namespace App\Support\SuperAdmin;

use App\Models\SuperAdmin\XDocumentTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Cache-backed resolver for per-company printable document templates (Phase 18).
 *
 * Resolution order for a doc type: exact `doc_type` row → company `all` row →
 * built-in defaults. Every print view reads through here so a Super-Admin
 * preset switch takes effect immediately (cache is forgotten on write).
 */
class SuperAdminDocumentTemplateResolver
{
    /** @var array<int, array<string, array<string, mixed>>> raw rows keyed by company, then doc_type */
    private array $memory = [];

    /**
     * @return array{
     *     exists: bool,
     *     doc_type: string,
     *     template_preset: string,
     *     paper_size: string,
     *     accent_color: string,
     *     show_qr_barcode: bool,
     *     show_signature_box: bool,
     *     show_batch_lot: bool,
     *     show_gst_header_fields: bool,
     *     header_note: ?string,
     *     footer_terms: ?string,
     * }
     */
    public function forCompany(?int $companyId, string $docType): array
    {
        $defaults = [
            'exists' => false,
            'doc_type' => $docType,
            'template_preset' => 'classic_a4',
            'paper_size' => 'A4',
            'accent_color' => '#4f46e5',
            'show_qr_barcode' => true,
            'show_signature_box' => true,
            'show_batch_lot' => true,
            'show_gst_header_fields' => false,
            'header_note' => null,
            'footer_terms' => null,
        ];

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        $rows = $this->rowsFor($companyId);
        $match = $rows[$docType] ?? $rows['all'] ?? null;

        return $match === null ? $defaults : array_merge($defaults, $match, ['exists' => true, 'doc_type' => $docType]);
    }

    /**
     * The CSS class every print view carries so the 4 presets style themselves.
     */
    public function presetClass(?int $companyId, string $docType): string
    {
        $preset = $this->forCompany($companyId, $docType)['template_preset'];

        return in_array($preset, array_keys(XDocumentTemplate::PRESETS), true) ? $preset : 'classic_a4';
    }

    public function forget(?int $companyId): void
    {
        if ($companyId === null) {
            return;
        }

        unset($this->memory[$companyId]);
        Cache::forget($this->cacheKey($companyId));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rowsFor(int $companyId): array
    {
        if (isset($this->memory[$companyId])) {
            return $this->memory[$companyId];
        }

        $rows = Cache::remember($this->cacheKey($companyId), now()->addMinutes(10), function () use ($companyId): array {
            $connection = config('superadmin.connection');
            if (! Schema::connection($connection)->hasTable('x_document_templates')) {
                return [];
            }

            return XDocumentTemplate::query()
                ->where('company_id', $companyId)
                ->get()
                ->mapWithKeys(fn (XDocumentTemplate $t): array => [
                    $t->doc_type => $t->only([
                        'template_preset', 'paper_size', 'accent_color',
                        'show_qr_barcode', 'show_signature_box', 'show_batch_lot', 'show_gst_header_fields',
                        'header_note', 'footer_terms',
                    ]),
                ])
                ->all();
        });

        return $this->memory[$companyId] = $rows;
    }

    private function cacheKey(int $companyId): string
    {
        return "superadmin.template.company.{$companyId}";
    }
}
