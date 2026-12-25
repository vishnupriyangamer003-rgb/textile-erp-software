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

use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XDocumentTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Transactional writer for Phase 18 printable document templates.
 * Every change lands in ONE transaction + an immutable x_control_audits row.
 */
class SuperAdminDocumentTemplateService
{
    public function __construct(
        private readonly SuperAdminDocumentTemplateResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(Company $company, string $docType, array $data, User $actor, string $reason, ?string $ip = null): XDocumentTemplate
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A change reason is required for print template updates.');
        }

        if (! array_key_exists($docType, XDocumentTemplate::DOC_TYPES)) {
            throw new SuperAdminException("Unsupported document type [{$docType}].");
        }

        return DB::transaction(function () use ($company, $docType, $data, $actor, $reason, $ip): XDocumentTemplate {
            $template = XDocumentTemplate::query()->firstOrNew([
                'company_id' => $company->id,
                'doc_type' => $docType,
            ]);

            $keys = [
                'template_preset', 'paper_size', 'accent_color',
                'show_qr_barcode', 'show_signature_box', 'show_batch_lot', 'show_gst_header_fields',
                'header_note', 'footer_terms',
            ];
            $before = $template->exists ? $template->only($keys) : null;

            $template->fill([
                'template_preset' => $data['template_preset'],
                'paper_size' => $data['paper_size'],
                'accent_color' => $data['accent_color'],
                'show_qr_barcode' => (bool) ($data['show_qr_barcode'] ?? false),
                'show_signature_box' => (bool) ($data['show_signature_box'] ?? false),
                'show_batch_lot' => (bool) ($data['show_batch_lot'] ?? false),
                'show_gst_header_fields' => (bool) ($data['show_gst_header_fields'] ?? false),
                'header_note' => $this->nullIfEmpty($data['header_note'] ?? null),
                'footer_terms' => $this->nullIfEmpty($data['footer_terms'] ?? null),
                'updated_by' => $actor->id,
            ]);
            $template->save();

            $this->recordAudit(
                $company->id,
                $actor->id,
                $before === null ? 'created' : 'updated',
                $before,
                $template->only($keys),
                $reason,
                $ip,
            );
            $this->resolver->forget($company->id);

            return $template;
        });
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(int $companyId, int $actorId, string $action, ?array $before, array $after, string $reason, ?string $ip): void
    {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => 'document_template',
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
