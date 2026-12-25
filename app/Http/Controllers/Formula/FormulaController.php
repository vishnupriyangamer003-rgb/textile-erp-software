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

namespace App\Http\Controllers\Formula;

use App\Http\Controllers\Controller;
use App\Http\Requests\Formula\StoreFormulaRequest;
use App\Http\Requests\Formula\UpdateFormulaVersionRequest;
use App\Models\Branch;
use App\Models\Formula;
use App\Models\FormulaType;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Formula\FormulaEngine;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Formula engine screens (PLAN Phase 7, M7).
 *
 * Every write goes through {@see FormulaService} — the controller never sets a
 * version status or rewrites an expression by hand. Draft versions are editable,
 * approved versions are immutable (a new draft is cloned instead), and the
 * approval gate refuses a version whose stored test cases do not pass.
 */
class FormulaController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = trim((string) $request->query('q', ''));

        $formulas = Formula::query()
            ->forCompany($companyId)
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')
                ->orWhere('description', 'like', '%'.$term.'%')))
            ->with(['type', 'product', 'versions.outputUnit'])
            ->orderBy('code')
            ->get();

        return view('formulas.index', [
            'formulas' => $formulas,
            'term' => $term,
        ]);
    }

    public function create(): View
    {
        return view('formulas.create', $this->formData());
    }

    public function store(StoreFormulaRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['company_id'] = $this->scope()->id();
        $data['variables'] = $this->decodeVariables($data['variables'] ?? []);
        $data['conditions'] = $data['conditions'] ?? [];
        $data['tests'] = $this->decodeTests($data['tests'] ?? []);

        try {
            $formula = app(FormulaService::class)->createFormula($data, $request->user());
        } catch (FormulaException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('formulas.show', $formula)
            ->with('success', "Formula {$formula->code} created as draft v1.");
    }

    public function show(Request $request, Formula $formula): View
    {
        $this->denyUnlessInScope($formula);
        $formula->load(['type', 'product', 'versions.outputUnit', 'versions.variables.unit', 'versions.conditions', 'versions.tests']);

        $version = $this->resolveSelectedVersion($formula, $request);

        return view('formulas.show', $this->showData($formula, $version));
    }

    public function edit(Formula $formula, FormulaVersion $version): View|RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        if ($version->status !== FormulaVersion::STATUS_DRAFT) {
            return redirect()
                ->route('formulas.show', ['formula' => $formula, 'version' => $version->id])
                ->with('error', "v{$version->version_no} is {$version->status}; clone a new draft to change it.");
        }

        $version->load(['variables.unit', 'conditions', 'tests', 'outputUnit']);

        return view('formulas.edit', $this->formData($formula) + [
            'formula' => $formula,
            'version' => $version,
        ]);
    }

    public function update(UpdateFormulaVersionRequest $request, Formula $formula, FormulaVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        $data = $request->validated();

        if (array_key_exists('variables', $data)) {
            $data['variables'] = $this->decodeVariables($data['variables'] ?? []);
        }

        if (array_key_exists('tests', $data)) {
            $data['tests'] = $this->decodeTests($data['tests'] ?? []);
        }

        try {
            $version = app(FormulaService::class)->updateVersion($version, $data, $request->user());
        } catch (FormulaException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('formulas.show', ['formula' => $formula, 'version' => $version->id])
            ->with('success', "Draft v{$version->version_no} saved.");
    }

    public function storeVersion(Request $request, Formula $formula): RedirectResponse
    {
        $this->denyUnlessInScope($formula);

        try {
            $version = app(FormulaService::class)->createNewVersion($formula, $request->user());
        } catch (FormulaException|QueryException $exception) {
            return back()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('formulas.show', ['formula' => $formula, 'version' => $version->id])
            ->with('success', "Draft v{$version->version_no} cloned — edit it, run its tests, then approve.");
    }

    public function approve(Request $request, Formula $formula, FormulaVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        $data = $request->validate([
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        try {
            $approved = app(FormulaService::class)->approve(
                $version,
                $request->user(),
                $data['effective_from'] ?? null,
                $data['effective_to'] ?? null,
            );
        } catch (FormulaException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('formulas.show', ['formula' => $formula, 'version' => $approved->id])
            ->with('success', "v{$approved->version_no} approved — effective {$approved->effective_from?->toDateString()}.");
    }

    public function retire(Request $request, Formula $formula, FormulaVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        try {
            $retired = app(FormulaService::class)->retire($version, $request->user());
        } catch (FormulaException|QueryException $exception) {
            return back()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('formulas.show', ['formula' => $formula, 'version' => $retired->id])
            ->with('success', "v{$retired->version_no} retired — it can no longer be used by a BOM.");
    }

    public function runTests(Request $request, Formula $formula, FormulaVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        try {
            $summary = app(FormulaService::class)->runTests($version);
        } catch (FormulaException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = "{$summary['passed']} of {$summary['total']} test case(s) passed.";

        return redirect()
            ->route('formulas.show', ['formula' => $formula, 'version' => $version->id])
            ->with($summary['failed'] > 0 ? 'error' : 'success', $message);
    }

    public function preview(Request $request, Formula $formula, FormulaVersion $version): View|RedirectResponse
    {
        $this->denyUnlessInScope($formula);
        $this->assertVersionBelongs($formula, $version);

        $rawInputs = $request->input('inputs', []);
        $inputs = [];

        foreach (is_array($rawInputs) ? $rawInputs : [] as $code => $value) {
            if (is_array($value)) {
                $inputs[$code] = [
                    'value' => $value['value'] ?? null,
                    'unit_id' => ($value['unit_id'] ?? '') === '' ? null : $value['unit_id'],
                ];
            } else {
                $inputs[$code] = $value;
            }
        }

        try {
            $preview = app(FormulaEngine::class)->evaluate(
                version: $version,
                inputs: $inputs,
                product: $formula->product,
                actor: $request->user(),
            );
        } catch (FormulaException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $formula->load(['type', 'product', 'versions.outputUnit', 'versions.variables.unit', 'versions.conditions', 'versions.tests']);

        return view('formulas.show', $this->showData($formula, $version) + [
            'preview' => $preview,
            'previewInputs' => $inputs,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function showData(Formula $formula, FormulaVersion $version): array
    {
        $version->loadMissing(['variables.unit', 'conditions', 'tests', 'outputUnit']);

        return [
            'formula' => $formula,
            'version' => $version,
            'versions' => $formula->versions,
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Formula $formula = null): array
    {
        $companyId = $this->scope()->id();

        return [
            'formula' => $formula,
            'formulaTypes' => FormulaType::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'attributes' => ProductAttribute::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'dataTypes' => FormulaVariable::TYPES,
            'sources' => FormulaVariable::SOURCES,
            'roundingModes' => FormulaVersion::ROUNDING_MODES,
        ];
    }

    private function resolveSelectedVersion(Formula $formula, Request $request): FormulaVersion
    {
        $versions = $formula->versions;

        if ($versions->isEmpty()) {
            abort(404, 'This formula has no versions.');
        }

        $requested = (int) $request->query('version', 0);

        if ($requested > 0) {
            $match = $versions->firstWhere('id', $requested);

            if ($match !== null) {
                return $match;
            }
        }

        return $versions->first();
    }

    private function denyUnlessInScope(Formula $formula): void
    {
        abort_unless($formula->company_id === $this->scope()->id(), 403, 'This formula belongs to another company.');
    }

    private function assertVersionBelongs(Formula $formula, FormulaVersion $version): void
    {
        abort_unless(
            $version->formula_id === $formula->id && $version->company_id === $formula->company_id,
            404,
            'That formula version does not belong to this formula.',
        );
    }

    /**
     * Normalise variable rows: blank option rows are dropped, booleans cast.
     *
     * @param  array<int, array<string, mixed>>  $variables
     * @return array<int, array<string, mixed>>
     */
    private function decodeVariables(array $variables): array
    {
        $clean = [];

        foreach ($variables as $row) {
            if (! is_array($row) || trim((string) ($row['code'] ?? '')) === '') {
                continue;
            }

            $clean[] = [
                'code' => $row['code'],
                'label' => $row['label'] ?? null,
                'data_type' => $row['data_type'] ?? FormulaVariable::TYPE_DECIMAL,
                'unit_id' => ($row['unit_id'] ?? '') === '' ? null : $row['unit_id'],
                'source_type' => $row['source_type'] ?? FormulaVariable::SOURCE_MANUAL,
                'source_attribute_id' => ($row['source_attribute_id'] ?? '') === '' ? null : $row['source_attribute_id'],
                'default_value' => ($row['default_value'] ?? '') === '' ? null : $row['default_value'],
                'min_value' => ($row['min_value'] ?? '') === '' ? null : $row['min_value'],
                'max_value' => ($row['max_value'] ?? '') === '' ? null : $row['max_value'],
                'is_required' => (bool) ($row['is_required'] ?? false),
            ];
        }

        return $clean;
    }

    /**
     * The stored test-case inputs are a JSON object typed into one field; decode
     * it here so a format mistake is a friendly message, not a 500.
     *
     * @param  array<int, array<string, mixed>>  $tests
     * @return array<int, array<string, mixed>>
     *
     * @throws FormulaException
     */
    private function decodeTests(array $tests): array
    {
        $clean = [];

        foreach ($tests as $row) {
            if (! is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }

            $raw = trim((string) ($row['inputs_json'] ?? ''));
            $decoded = $raw === '' ? [] : json_decode($raw, true);

            if (! is_array($decoded)) {
                throw new FormulaException("Test case \"{$row['name']}\" inputs must be a JSON object, e.g. {\"length\": 10}.");
            }

            $clean[] = [
                'name' => $row['name'],
                'inputs_json' => $decoded,
                'expected_result' => $row['expected_result'] ?? 0,
                'tolerance' => ($row['tolerance'] ?? '') === '' ? null : $row['tolerance'],
            ];
        }

        return $clean;
    }

    private function messageFor(FormulaException|QueryException $exception): string
    {
        if ($exception instanceof QueryException) {
            return 'That change conflicts with data already on record (a formula code may be duplicated).';
        }

        return $exception->getMessage();
    }
}
