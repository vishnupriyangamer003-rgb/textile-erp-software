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

use App\Support\CurrentCompany;
use App\Support\DataTransfer\BulkTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataTransferController extends Controller
{
    public function __construct(
        private readonly BulkTransferService $service,
        private readonly CurrentCompany $scope,
    ) {}

    public function index(Request $request): View
    {
        $selectedEntity = (string) $request->query('entity', 'products');
        if (! array_key_exists($selectedEntity, BulkTransferService::ENTITIES)) {
            $selectedEntity = 'products';
        }

        return view('data-transfer.index', [
            'entities' => BulkTransferService::ENTITIES,
            'selectedEntity' => $selectedEntity,
        ]);
    }

    public function template(Request $request, string $entity): StreamedResponse|BinaryFileResponse
    {
        $format = (string) $request->query('format', 'xlsx');

        return $this->service->downloadTemplate($entity, $format);
    }

    public function export(Request $request, string $entity): StreamedResponse|BinaryFileResponse
    {
        $format = (string) $request->query('format', 'xlsx');

        return $this->service->export($this->scope->id(), $entity, $format);
    }

    public function import(Request $request, string $entity): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);

        $result = $this->service->import(
            $this->scope->id(),
            $entity,
            $request->file('file'),
            $request->user(),
        );

        $redirect = redirect()->route('data-transfer.index', ['entity' => $entity])
            ->with('bulk_result', $result);

        if ($result['created'] > 0 || $result['updated'] > 0) {
            return $redirect->with(
                'success',
                "Import finished: {$result['created']} created, {$result['updated']} updated"
                .(count($result['errors']) > 0 ? ', '.count($result['errors']).' skipped.' : '.'),
            );
        }

        return $redirect->with('error', $result['errors'][0] ?? 'No rows were imported.');
    }
}
