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
use App\Models\Department;
use App\Models\ProductionStage;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Stage configuration (PLAN Phase 9, doc 11.2).
 *
 * The configured list is snapshotted onto every new order; editing or
 * retiring a stage never rewrites an order that already copied it.
 */
class ProductionStageController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = trim((string) $request->query('q', ''));

        $stages = ProductionStage::query()
            ->where('company_id', $companyId)
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('code', 'like', '%'.$term.'%')))
            ->with('department:id,code,name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('production.stages.index', [
            'stages' => $stages,
            'term' => $term,
            'departments' => Department::query()
                ->where('company_id', $this->scope()->id())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        ProductionStage::create($data + ['company_id' => $this->scope()->id()]);

        return redirect()
            ->route('production.stages.index')
            ->with('success', "Stage {$data['name']} added - new orders will snapshot it.");
    }

    public function update(Request $request, ProductionStage $productionStage): RedirectResponse
    {
        $this->denyUnlessInScope($productionStage);

        $productionStage->forceFill($this->validated($request, $productionStage))->save();

        return redirect()
            ->route('production.stages.index')
            ->with('success', "Stage {$productionStage->name} updated. Orders that already copied it keep their snapshot.");
    }

    public function destroy(ProductionStage $productionStage): RedirectResponse
    {
        $this->denyUnlessInScope($productionStage);

        // PLAN Phase 10: a stage that a route sequences or that holds WIP
        // history is RESTRICTed by the FKs — refuse with a readable message
        // instead of letting the constraint turn into a 500.
        if ($productionStage->hasChildren()) {
            return back()->with(
                'error',
                "Cannot delete \"{$productionStage->name}\" — a route or WIP history still references it. Deactivate it instead.",
            );
        }

        $name = $productionStage->name;
        $productionStage->delete();

        return redirect()
            ->route('production.stages.index')
            ->with('success', "Stage {$name} removed. Orders that already copied it keep their snapshot.");
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ProductionStage $stage = null): array
    {
        $companyId = $this->scope()->id();

        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('production_stages', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($stage?->id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['department_id'] = ($data['department_id'] ?? null) !== null && ($data['department_id'] ?? '') !== ''
            ? (int) $data['department_id']
            : null;

        return $data;
    }

    private function denyUnlessInScope(?ProductionStage $stage): void
    {
        abort_unless(
            $stage !== null && $stage->company_id === $this->scope()->id(),
            403,
            'This production stage belongs to another company.',
        );
    }
}
