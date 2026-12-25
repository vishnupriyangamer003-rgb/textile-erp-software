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

namespace App\Http\Controllers\Controls;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\DocumentSequence;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SettingsController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function roles(): View
    {
        $companyId = $this->scope()->id();

        $roles = Role::query()->with('permissions')->orderBy('name')->get();
        $permissions = Permission::query()->orderBy('name')->get();

        $sequences = $companyId === null
            ? collect()
            : DocumentSequence::query()->forCompany($companyId)->orderBy('document_type')->get();

        $attachments = $companyId === null
            ? collect()
            : Attachment::withTrashed()
                ->where('company_id', $companyId)
                ->with('uploader')
                ->latest('id')
                ->limit(50)
                ->get();

        return view('controls.settings.roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'sequences' => $sequences,
            'attachments' => $attachments,
        ]);
    }

    public function updateSequence(Request $request, DocumentSequence $sequence): RedirectResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $sequence->company_id === $companyId, 403);

        $data = $request->validate([
            'prefix' => ['required', 'string', 'max:24'],
            'next_number' => ['required', 'integer', 'min:1'],
            'padding' => ['required', 'integer', 'min:1', 'max:12'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $sequence->update([
            'prefix' => strtoupper(trim($data['prefix'])),
            'next_number' => (int) $data['next_number'],
            'padding' => (int) $data['padding'],
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        return back()->with('success', "Updated sequence {$sequence->document_type}.");
    }

    public function restoreAttachment(int $attachmentId): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $attachment = Attachment::withTrashed()->findOrFail($attachmentId);
        abort_unless($companyId !== null && (int) $attachment->company_id === $companyId, 403);

        if ($attachment->trashed()) {
            $attachment->restore();
        }

        return back()->with('success', "Restored attachment {$attachment->original_name}.");
    }

    public function destroyAttachment(Attachment $attachment): RedirectResponse
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $attachment->company_id === $companyId, 403);

        $name = $attachment->original_name;
        $attachment->delete();

        return back()->with('success', "Detached {$name}.");
    }
}
