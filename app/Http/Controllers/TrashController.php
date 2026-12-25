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

namespace App\Http\Controllers;

use App\Services\TrashService;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class TrashController extends Controller
{
    public function __construct(
        private readonly TrashService $trashService,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function index(Request $request): View
    {
        $companyId = $this->currentCompany->id();
        abort_if($companyId === null, 403, 'Select a company to view Trash.');

        $filterType = (string) $request->query('type', '');
        $items = $this->trashService->listTrashed($companyId, $filterType !== '' ? $filterType : null);
        $retentionDays = $this->trashService->retentionDays($companyId);

        return view('trash.index', [
            'items' => $items,
            'types' => TrashService::TYPES,
            'filterType' => $filterType,
            'retentionDays' => $retentionDays,
        ]);
    }

    public function restore(Request $request, string $type, int $id): RedirectResponse
    {
        $companyId = $this->currentCompany->id();
        abort_if($companyId === null, 403, 'Select a company to restore records.');

        try {
            $this->trashService->restore($type, $id, $companyId, $request->user());
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('trash.index')
            ->with('status', 'Record restored from Trash and returned to active lists.');
    }

    public function forceDelete(Request $request, string $type, int $id): RedirectResponse
    {
        $companyId = $this->currentCompany->id();
        abort_if($companyId === null, 403, 'Select a company to permanently delete records.');

        try {
            $backupPath = $this->trashService->forceDeleteWithBackup($type, $id, $companyId, $request->user());
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('trash.index')
            ->with('status', 'Record permanently deleted after saving permanent JSON backup ('.basename($backupPath).').');
    }
}
