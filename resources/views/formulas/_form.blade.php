{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
@php
    $isEdit = isset($version) && $version !== null;
    $v = $version ?? null;

    $defaultVariable = [
        'code' => '',
        'label' => '',
        'data_type' => 'decimal',
        'unit_id' => '',
        'source_type' => 'manual',
        'source_attribute_id' => '',
        'default_value' => '',
        'min_value' => '',
        'max_value' => '',
        'is_required' => true,
    ];

    $defaultCondition = [
        'priority' => 10,
        'label' => '',
        'condition_expression' => '',
        'override_expression' => '',
        'is_active' => true,
    ];

    $defaultTest = [
        'name' => '',
        'inputs_json' => '{}',
        'expected_result' => '',
        'tolerance' => '0.000001',
    ];

    $initialVariables = old('variables');
    if (! is_array($initialVariables) || $initialVariables === []) {
        $initialVariables = $v
            ? $v->variables->map(fn ($variable) => [
                'code' => $variable->code,
                'label' => $variable->label,
                'data_type' => $variable->data_type,
                'unit_id' => $variable->unit_id ? (string) $variable->unit_id : '',
                'source_type' => $variable->source_type,
                'source_attribute_id' => $variable->source_attribute_id ? (string) $variable->source_attribute_id : '',
                'default_value' => $variable->default_value ?? '',
                'min_value' => $variable->min_value !== null ? (string) $variable->min_value : '',
                'max_value' => $variable->max_value !== null ? (string) $variable->max_value : '',
                'is_required' => (bool) $variable->is_required,
            ])->values()->all()
            : [$defaultVariable];
    } else {
        $initialVariables = array_values(array_map(fn ($row) => array_merge($defaultVariable, is_array($row) ? $row : []), $initialVariables));
    }

    $initialConditions = old('conditions');
    if (! is_array($initialConditions)) {
        $initialConditions = $v
            ? $v->conditions->map(fn ($condition) => [
                'priority' => (string) $condition->priority,
                'label' => $condition->label,
                'condition_expression' => $condition->condition_expression,
                'override_expression' => $condition->override_expression,
                'is_active' => (bool) $condition->is_active,
            ])->values()->all()
            : [];
    } else {
        $initialConditions = array_values(array_map(fn ($row) => array_merge($defaultCondition, is_array($row) ? $row : []), $initialConditions));
    }

    $initialTests = old('tests');
    if (! is_array($initialTests)) {
        $initialTests = $v
            ? $v->tests->map(fn ($test) => [
                'name' => $test->name,
                'inputs_json' => json_encode($test->inputs_json ?? [], JSON_UNESCAPED_SLASHES),
                'expected_result' => (string) $test->expected_result,
                'tolerance' => (string) $test->tolerance,
            ])->values()->all()
            : [];
    } else {
        $initialTests = array_values(array_map(fn ($row) => array_merge($defaultTest, is_array($row) ? $row : []), $initialTests));
    }

    $attributesJson = $attributes->map(fn ($attribute) => ['id' => (string) $attribute->id, 'label' => $attribute->code.' — '.$attribute->name])->values();
@endphp

@if ($errors->any())
    <ul class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<div class="space-y-6"
     x-data="{
         variables: @js($initialVariables),
         conditions: @js($initialConditions),
         tests: @js($initialTests),
         attributes: @js($attributesJson),
         addVariable() { this.variables.push(@js($defaultVariable)); },
         removeVariable(i) { if (this.variables.length > 1) this.variables.splice(i, 1); },
         addCondition() { this.conditions.push(@js($defaultCondition)); },
         removeCondition(i) { this.conditions.splice(i, 1); },
         addTest() { this.tests.push(@js($defaultTest)); },
         removeTest(i) { this.tests.splice(i, 1); }
     }">

    @unless ($isEdit)
        <x-card title="Formula header" subtitle="A formula belongs to a company and optionally to one product.">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label" for="formula_type_id"><span class="text-rose-500">*</span> Formula type</label>
                    <select id="formula_type_id" name="formula_type_id" required class="field">
                        <option value="">Select type…</option>
                        @foreach ($formulaTypes as $type)
                            <option value="{{ $type->id }}" @selected((string) old('formula_type_id') === (string) $type->id)>
                                {{ $type->code }} — {{ $type->name }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('formula_type_id')" class="mt-1" />
                </div>

                <div>
                    <label class="field-label" for="product_id">Product (optional)</label>
                    <select id="product_id" name="product_id" class="field">
                        <option value="">Company-wide / not product specific</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>
                                {{ $product->code }} — {{ $product->name }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
                </div>

                <div>
                    <label class="field-label" for="branch_id">Branch</label>
                    <select id="branch_id" name="branch_id" class="field">
                        <option value="">Company-wide</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>
                                {{ $branch->code }} — {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
                </div>

                <x-text-field label="Code" name="code" :value="old('code')" required placeholder="FRM-SHIRT-FAB" hint="Uppercase, unique per company." />
                <x-text-field label="Name" name="name" required placeholder="Shirt fabric consumption" />
                <x-text-field label="Description" name="description" placeholder="What this calculation is for" />
            </div>
        </x-card>
    @endunless

    <x-card title="Calculation" subtitle="Allowed syntax: numbers, variables, + − × ÷ % ^, parentheses, approved functions and IF/ELSE conditions.">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="field-label" for="expression"><span class="text-rose-500">*</span> Expression</label>
                <input id="expression" name="expression" type="text" required
                       value="{{ old('expression', $v?->expression) }}"
                       placeholder="pieces * 1.8 * 1.05" class="field font-mono">
                <x-input-error :messages="$errors->get('expression')" class="mt-1" />
            </div>

            <div>
                <label class="field-label" for="output_unit_id"><span class="text-rose-500">*</span> Output unit</label>
                <select id="output_unit_id" name="output_unit_id" required class="field">
                    <option value="">Select unit…</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((string) old('output_unit_id', $v?->output_unit_id) === (string) $unit->id)>
                            {{ $unit->code }}{{ $unit->symbol ? ' ('.$unit->symbol.')' : '' }} — {{ $unit->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('output_unit_id')" class="mt-1" />
            </div>

            <x-text-field label="Wastage %" name="wastage_pct" type="number" :value="old('wastage_pct', $v?->wastage_pct ?? 0)" hint="Added after the raw result: result × (1 + wastage ÷ 100)." />
            <x-text-field label="Precision (0–6 dp)" name="precision" type="number" :value="old('precision', $v?->precision ?? 6)" />
            <x-text-field label="Minimum result" name="min_result" type="number" :value="old('min_result', $v?->min_result)" hint="Blank = no floor." />
            <x-text-field label="Maximum result" name="max_result" type="number" :value="old('max_result', $v?->max_result)" hint="Blank = no ceiling." />

            <div>
                <label class="field-label" for="rounding_mode">Rounding</label>
                <select id="rounding_mode" name="rounding_mode" class="field">
                    @foreach ($roundingModes as $mode)
                        <option value="{{ $mode }}" @selected(old('rounding_mode', $v?->rounding_mode ?? 'half_up') === $mode)>
                            {{ ucwords(str_replace('_', ' ', $mode)) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <x-text-field label="Effective from" name="effective_from" type="date" :value="old('effective_from', $v?->effective_from?->toDateString())" />
            <x-text-field label="Effective to" name="effective_to" type="date" :value="old('effective_to', $v?->effective_to?->toDateString())" />
            <x-text-field label="Change notes" name="change_notes" :value="old('change_notes', $v?->change_notes)" placeholder="Why this version exists" />
        </div>
    </x-card>

    <x-card title="Variables" subtitle="Every variable used by the expression must be declared here. Units are converted to the declared unit before evaluation.">
        <x-slot name="actions">
            <button type="button" @click="addVariable()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add variable
            </button>
        </x-slot>

        <div class="space-y-4">
            <template x-for="(row, index) in variables" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft" x-text="'Variable #' + (index + 1)"></span>
                        <button type="button" x-show="variables.length > 1" @click="removeVariable(index)"
                                class="btn-icon-danger" title="Remove variable" aria-label="Remove variable">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'var-code-' + index">Code *</label>
                            <input :id="'var-code-' + index" :name="'variables[' + index + '][code]'"
                                   x-model="row.code" type="text" required
                                   placeholder="pieces" class="field font-mono">
                        </div>
                        <div>
                            <label class="field-label" :for="'var-label-' + index">Label</label>
                            <input :id="'var-label-' + index" :name="'variables[' + index + '][label]'"
                                   x-model="row.label" type="text" placeholder="Pieces" class="field">
                        </div>
                        <div>
                            <label class="field-label" :for="'var-type-' + index">Data type</label>
                            <select :id="'var-type-' + index" :name="'variables[' + index + '][data_type]'"
                                    x-model="row.data_type" class="field">
                                @foreach ($dataTypes as $type)
                                    <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label" :for="'var-unit-' + index">Unit</label>
                            <select :id="'var-unit-' + index" :name="'variables[' + index + '][unit_id]'"
                                    x-model="row.unit_id" class="field">
                                <option value="">Dimensionless</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label" :for="'var-source-' + index">Source</label>
                            <select :id="'var-source-' + index" :name="'variables[' + index + '][source_type]'"
                                    x-model="row.source_type" class="field">
                                @foreach ($sources as $source)
                                    <option value="{{ $source }}">{{ ucwords(str_replace('_', ' ', $source)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label" :for="'var-attr-' + index">Source attribute</label>
                            <select :id="'var-attr-' + index" :name="'variables[' + index + '][source_attribute_id]'"
                                    x-model="row.source_attribute_id" class="field">
                                <option value="">None</option>
                                @foreach ($attributes as $attribute)
                                    <option value="{{ $attribute->id }}">{{ $attribute->code }} — {{ $attribute->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label" :for="'var-default-' + index">Default value</label>
                            <input :id="'var-default-' + index" :name="'variables[' + index + '][default_value]'"
                                   x-model="row.default_value" type="text" class="field">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="field-label" :for="'var-min-' + index">Min</label>
                                <input :id="'var-min-' + index" :name="'variables[' + index + '][min_value]'"
                                       x-model="row.min_value" type="number" step="any" class="field">
                            </div>
                            <div>
                                <label class="field-label" :for="'var-max-' + index">Max</label>
                                <input :id="'var-max-' + index" :name="'variables[' + index + '][max_value]'"
                                       x-model="row.max_value" type="number" step="any" class="field">
                            </div>
                        </div>
                    </div>

                    <input type="hidden" :name="'variables[' + index + '][is_required]'" :value="row.is_required ? 1 : 0">
                    <label class="mt-3 inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" x-model="row.is_required" class="rounded border-surface-line">
                        Required input
                    </label>
                </div>
            </template>
        </div>
    </x-card>

    <x-card title="Conditions" subtitle="First active rule (lowest priority number) whose condition is true replaces the base expression.">
        <x-slot name="actions">
            <button type="button" @click="addCondition()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add condition
            </button>
        </x-slot>

        @if ($initialConditions === [])
            <p class="text-sm text-surface-soft">No conditions — the base expression always runs.</p>
        @endif

        <div class="space-y-4">
            <template x-for="(row, index) in conditions" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft" x-text="'Rule #' + (index + 1)"></span>
                        <button type="button" @click="removeCondition(index)" class="btn-icon-danger"
                                title="Remove condition" aria-label="Remove condition">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'cond-priority-' + index">Priority</label>
                            <input :id="'cond-priority-' + index" :name="'conditions[' + index + '][priority]'"
                                   x-model="row.priority" type="number" min="1" class="field">
                        </div>
                        <div>
                            <label class="field-label" :for="'cond-label-' + index">Label</label>
                            <input :id="'cond-label-' + index" :name="'conditions[' + index + '][label]'"
                                   x-model="row.label" type="text" placeholder="Size XL" class="field">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="field-label" :for="'cond-when-' + index">Condition *</label>
                            <input :id="'cond-when-' + index" :name="'conditions[' + index + '][condition_expression]'"
                                   x-model="row.condition_expression" type="text" required
                                   placeholder="size == 'XL'" class="field font-mono">
                        </div>
                        <div class="sm:col-span-2 lg:col-span-4">
                            <label class="field-label" :for="'cond-override-' + index">Override expression *</label>
                            <input :id="'cond-override-' + index" :name="'conditions[' + index + '][override_expression]'"
                                   x-model="row.override_expression" type="text" required
                                   placeholder="pieces * 2.2" class="field font-mono">
                        </div>
                    </div>

                    <input type="hidden" :name="'conditions[' + index + '][is_active]'" :value="row.is_active ? 1 : 0">
                    <label class="mt-3 inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" x-model="row.is_active" class="rounded border-surface-line">
                        Active
                    </label>
                </div>
            </template>
        </div>
    </x-card>

    <x-card title="Test cases" subtitle="Approval is refused unless every stored case passes. Inputs are a JSON object of variable → value.">
        <x-slot name="actions">
            <button type="button" @click="addTest()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add test
            </button>
        </x-slot>

        @if ($initialTests === [])
            <p class="mb-2 text-sm text-surface-soft">No test cases yet — add at least one before approval.</p>
        @endif

        <div class="space-y-4">
            <template x-for="(row, index) in tests" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft" x-text="'Test #' + (index + 1)"></span>
                        <button type="button" @click="removeTest(index)" class="btn-icon-danger"
                                title="Remove test" aria-label="Remove test">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'test-name-' + index">Name *</label>
                            <input :id="'test-name-' + index" :name="'tests[' + index + '][name]'"
                                   x-model="row.name" type="text" required placeholder="100 pieces" class="field">
                        </div>
                        <div>
                            <label class="field-label" :for="'test-expected-' + index">Expected result *</label>
                            <input :id="'test-expected-' + index" :name="'tests[' + index + '][expected_result]'"
                                   x-model="row.expected_result" type="number" step="any" required class="field">
                        </div>
                        <div>
                            <label class="field-label" :for="'test-tolerance-' + index">Tolerance</label>
                            <input :id="'test-tolerance-' + index" :name="'tests[' + index + '][tolerance]'"
                                   x-model="row.tolerance" type="number" step="any" min="0" class="field">
                        </div>
                        <div>
                            <label class="field-label" :for="'test-inputs-' + index">Inputs (JSON)</label>
                            <input :id="'test-inputs-' + index" :name="'tests[' + index + '][inputs_json]'"
                                   x-model="row.inputs_json" type="text" placeholder='{"pieces": 100}' class="field font-mono">
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" class="btn-primary">{{ $isEdit ? 'Save draft' : 'Save formula' }}</button>
            <a href="{{ $isEdit ? route('formulas.show', ['formula' => $formula, 'version' => $v->id]) : route('formulas.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
