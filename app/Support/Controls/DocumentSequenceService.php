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

namespace App\Support\Controls;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/**
 * Atomic, per-company document numbering (PLAN Phase 11, M12).
 */
class DocumentSequenceService
{
    /**
     * Atomically allocate and format the next document number for `(company, type)`.
     *
     * @throws ControlsException
     */
    public function nextNumber(
        int $companyId,
        string $documentType,
        ?string $defaultPrefix = null,
        int $defaultPadding = 6,
    ): string {
        $type = trim($documentType);

        if ($type === '') {
            throw new ControlsException('Document type is required for sequence numbering.');
        }

        return DB::transaction(function () use ($companyId, $type, $defaultPrefix, $defaultPadding): string {
            $sequence = DocumentSequence::query()
                ->where('company_id', $companyId)
                ->where('document_type', $type)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                $prefix = $defaultPrefix !== null && trim($defaultPrefix) !== ''
                    ? strtoupper(trim($defaultPrefix))
                    : strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $type), 0, 4)).'-';

                $sequence = DocumentSequence::create([
                    'company_id' => $companyId,
                    'document_type' => $type,
                    'prefix' => $prefix,
                    'next_number' => 1,
                    'padding' => max(1, min(12, $defaultPadding)),
                    'is_active' => true,
                ]);
            }

            if (! $sequence->is_active) {
                throw new ControlsException("Document sequence '{$type}' is inactive.");
            }

            $current = (int) $sequence->next_number;
            $formatted = $sequence->formatNumber($current);

            $sequence->forceFill(['next_number' => $current + 1])->save();

            return $formatted;
        });
    }
}
