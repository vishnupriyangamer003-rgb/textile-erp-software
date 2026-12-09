<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Support\CurrentCompany;
use App\Support\Ui\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse|View
    {
        $companyId = app(CurrentCompany::class)->id();
        $term = $request->string('q')->trim()->toString();

        $results = $companyId === null || $term === ''
            ? []
            : app(GlobalSearchService::class)->search($companyId, $request->user(), $term);

        if ($request->wantsJson() || $request->boolean('json')) {
            return response()->json(['query' => $term, 'results' => $results]);
        }

        return view('floor.search', [
            'term' => $term,
            'results' => $results,
        ]);
    }
}
