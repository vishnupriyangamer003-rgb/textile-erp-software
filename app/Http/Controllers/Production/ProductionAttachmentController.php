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

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreProductionAttachmentRequest;
use App\Models\Attachment;
use App\Models\ProductionOrder;
use App\Support\Controls\AttachmentException;
use App\Support\Controls\AttachmentService;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Job cards / spec sheets attached to a production order (PLAN 2.1
 * attach & drop). Shares the ONE AttachmentService used by quality and BOM,
 * so MIME/size limits, audit rows and safe detach behave identically.
 */
class ProductionAttachmentController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function store(StoreProductionAttachmentRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $data = $request->validated();

        $target = ProductionOrder::query()->find($data['attachable_id']);

        if ($target === null) {
            return back()->with('error', 'Target production order was not found.');
        }

        abort_unless($companyId !== null && (int) $target->company_id === $companyId, 403);

        try {
            $attachment = app(AttachmentService::class)->attach(
                $target,
                $request->file('file'),
                $request->user(),
                $data['category'] ?? null,
                $data['caption'] ?? null,
            );
        } catch (AttachmentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Attached {$attachment->original_name}.");
    }

    public function download(Request $request, Attachment $attachment): StreamedResponse
    {
        $this->denyUnlessInScope($attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        if ($request->boolean('preview') && ($attachment->isImage() || $attachment->mime_type === 'application/pdf')) {
            return $disk->response($attachment->path, $attachment->original_name, [
                'Content-Type' => $attachment->mime_type,
            ]);
        }

        return $disk->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Attachment $attachment): RedirectResponse
    {
        $this->denyUnlessInScope($attachment);

        $name = $attachment->original_name;
        app(AttachmentService::class)->detach($attachment);

        return back()->with('success', "Detached {$name}.");
    }

    /**
     * Same-company check plus a 404 (never 403) when the attachment belongs
     * to a different module - a quality certificate under a production URL
     * is "not found", not "forbidden", and the authz matrix allow-runs must
     * never see a 403 from a role that holds the ability.
     */
    private function denyUnlessInScope(Attachment $attachment): void
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $attachment->company_id === $companyId, 403);

        abort_unless(
            in_array($attachment->attachable_type, ['production_order', ProductionOrder::class], true)
            && (int) $attachment->attachable_id > 0
            && ProductionOrder::query()->whereKey($attachment->attachable_id)->exists(),
            404,
        );
    }
}
