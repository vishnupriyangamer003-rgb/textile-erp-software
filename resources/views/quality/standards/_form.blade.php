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
    $editing = isset($standard) && $standard !== null;

    $initialCriteria = old('criteria');
    if (! is_array($initialCriteria)) {
        $initialCriteria = $editing
            ? $standard->criteria->map(fn ($criterion) => [
                'id' => $criterion->id,
                'name' => $criterion->name,
                'data_type' => $criterion->data_type,
                'unit_id' => $criterion->unit_id,
                'min_value' => $criterion->min_value,
                'max_value' => $criterion->max_value,
                'is_mandatory' => $criterion->is_mandatory,
                'sort_order' => $criterion->sort_order,
                'help_text' => $criterion->help_text,
            ])->values()->all()
            : [['id' => null, 'name' => '', 'data_type' => 'decimal', 'unit_id' => null, 'min_value' => null, 'max_value' => null, 'is_mandatory' => true, 'sort_order' => null, 'help_text' => null]];
    }

    $initialCriteria = array_values(array_map(fn ($row) => array_merge([
        'id' => null, 'name' => '', 'data_type' => 'decimal', 'unit_id' => null,
        'min_value' => null, 'max_value' => null, 'is_mandatory' => false,
        'sort_order' => null, 'help_text' => null,
    ], is_array($row) ? $row : []), $initialCriteria));

    $typeLabels = [
        'decimal' => 'Decimal (measured number)',
        'integer' => 'Whole number',
        'measurement' => 'Measurement',
        'boolean' => 'Yes / No',
        'text' => 'Text',
        'date' => 'Date',
    ];
@endphp

<form method="post"
      action="{{ $editing ? route('quality.standards.update', $standard) : route('quality.standards.store') }}"
      x-data="{
          appliesTo: @js((string) old('applies_to', $editing ? $standard->applies_to : 'all')),
          criteria: @js($initialCriteria),
          numeric(type) {
              return ['decimal', 'integer', 'measurement'].includes(type);
          },
          addCriterion() {
              this.criteria.push({ id: null, name: '', data_type: 'decimal', unit_id: null, min_value: null, max_value: null, is_mandatory: true, sort_order: null, help_text: null });
          },
          removeCriterion(index) {
              this.criteria.splice(index, 1);
          }
      }">
    @csrf
    @if ($editing) @method('PUT') @endif

    <x-card title="Standard">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-text-field label="Code" name="code" :value="old('code', $standard?->code)" required placeholder="QS-INCOMING-YARN"
                          hint="Unique within the company — A–Z, 0–9, dash." />

            <x-text-field label="Name" name="name" :value="old('name', $standard?->name)" required placeholder="Incoming yarn check" />

            <div>
                <label for="applies_to" class="field-label"><span class="text-rose-500">*</span> Applies to</label>
                <select id="applies_to" name="applies_to" class="field" x-model="appliesTo">
                    <option value="all" @selected((string) old('applies_to', $standard?->applies_to ?? 'all') === 'all')>Every product</option>
                    <option value="product_type" @selected((string) old('applies_to', $standard?->applies_to ?? 'all') === 'product_type')>A product type</option>
                    <option value="product" @selected((string) old('applies_to', $standard?->applies_to ?? 'all') === 'product')>A single item</option>
                    <option value="receipt" @selected((string) old('applies_to', $standard?->applies_to ?? 'all') === 'receipt')>One goods receipt</option>
                </select>
                <x-input-error :messages="$errors->get('applies_to')" class="mt-1" />
            </div>

            <x-select-field label="Inspection stage" name="inspection_stage" required
                            :options="[
                                'receipt' => 'Incoming / receipt',
                                'in_process' => 'In process',
                                'final' => 'Final',
                            ]"
                            :value="old('inspection_stage', $standard?->inspection_stage ?? 'receipt')" />
        </div>

        {{-- The scope column the chosen axis needs, and only that one. --}}
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div x-show="appliesTo === 'product_type'" x-cloak>
                <label for="product_type_id" class="field-label"><span class="text-rose-500">*</span> Product type</label>
                <select id="product_type_id" name="product_type_id" class="field">
                    <option value="">Choose a product type…</option>
                    @foreach ($productTypes as $type)
                        <option value="{{ $type->id }}" @selected((string) old('product_type_id', $standard?->product_type_id) === (string) $type->id)>
                            {{ $type->code }} — {{ $type->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('product_type_id')" class="mt-1" />
            </div>

            <div x-show="appliesTo === 'product'" x-cloak>
                <label for="product_id" class="field-label"><span class="text-rose-500">*</span> Item</label>
                <select id="product_id" name="product_id" class="field">
                    <option value="">Choose a product…</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((string) old('product_id', $standard?->product_id) === (string) $product->id)>
                            {{ $product->code }} — {{ $product->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
            </div>

            <div x-show="appliesTo === 'receipt'" x-cloak>
                <label for="goods_receipt_id" class="field-label"><span class="text-rose-500">*</span> Goods receipt</label>
                <select id="goods_receipt_id" name="goods_receipt_id" class="field">
                    <option value="">Choose a receipt…</option>
                    @foreach ($receipts as $receipt)
                        <option value="{{ $receipt->id }}" @selected((string) old('goods_receipt_id', $standard?->goods_receipt_id) === (string) $receipt->id)>
                            {{ $receipt->grn_number }} ({{ $receipt->status }})
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('goods_receipt_id')" class="mt-1" />
            </div>

            <x-select-field label="Branch (optional)" name="branch_id"
                            :options="$branches->mapWithKeys(fn ($branch) => [$branch->id => $branch->code.' — '.$branch->name])->all()"
                            :value="old('branch_id', $standard?->branch_id)"
                            placeholder="All branches" />
        </div>

        <div class="mt-4">
            <x-textarea-field label="Description" name="description" :value="old('description', $standard?->description)" />
            <p class="mt-1 text-xs text-surface-soft">What this standard is for, and when an inspector should reach for it.</p>
        </div>

        <label class="mt-4 flex items-center gap-2 text-sm text-surface-ink">
            <input type="checkbox" name="is_active" value="1" class="rounded border-surface-line text-brand-600"
                   @checked(old('is_active', $standard?->is_active ?? true))>
            Active — offered to new inspections
        </label>
        <x-input-error :messages="$errors->get('is_active')" class="mt-1" />
    </x-card>

    <x-card title="Criteria" class="mt-6">
        <p class="mb-4 text-sm text-surface-soft">
            One measurable per row. Numeric criteria take an inclusive min/max band — a reading
            outside it fails; a mandatory criterion must be read before the inspection can be signed off.
        </p>

        <template x-for="(criterion, index) in criteria" :key="index">
            <div class="mb-4 rounded-lg border border-surface-line bg-surface-muted/40 p-4">
                <div class="grid gap-3 sm:grid-cols-12">
                    <div class="sm:col-span-4">
                        <label class="field-label" :for="'criterion_name_' + index"><span class="text-rose-500">*</span> Criterion</label>
                        <input type="text" class="field" :id="'criterion_name_' + index"
                               :name="'criteria[' + index + '][name]'" x-model="criterion.name"
                               placeholder="Moisture %" autocomplete="off">
                        <input type="hidden" :name="'criteria[' + index + '][id]'" :value="criterion.id ?? ''">
                    </div>

                    <div class="sm:col-span-3">
                        <label class="field-label" :for="'criterion_type_' + index">Type</label>
                        <select class="field" :id="'criterion_type_' + index"
                                :name="'criteria[' + index + '][data_type]'" x-model="criterion.data_type">
                            @foreach ($dataTypes as $type)
                                <option value="{{ $type }}">{{ $typeLabels[$type] ?? $type }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-3">
                        <label class="field-label" :for="'criterion_unit_' + index">Unit</label>
                        <select class="field" :id="'criterion_unit_' + index"
                                :name="'criteria[' + index + '][unit_id]'" x-model="criterion.unit_id">
                            <option value="">— none —</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->code }}{{ $unit->symbol ? ' ('.$unit->symbol.')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-2 flex items-end justify-end pb-1">
                        <button type="button" class="btn-icon-danger" x-show="criteria.length > 1"
                                @click="removeCriterion(index)"
                                :aria-label="'Remove criterion ' + (index + 1)" title="Remove criterion">
                            <x-icon name="trash" :size="16" />
                        </button>
                    </div>

                    <div class="sm:col-span-3" x-show="numeric(criterion.data_type)" x-cloak>
                        <label class="field-label" :for="'criterion_min_' + index">Min</label>
                        <input type="number" step="any" class="field" :id="'criterion_min_' + index"
                               :name="'criteria[' + index + '][min_value]'" x-model="criterion.min_value" placeholder="0">
                    </div>

                    <div class="sm:col-span-3" x-show="numeric(criterion.data_type)" x-cloak>
                        <label class="field-label" :for="'criterion_max_' + index">Max</label>
                        <input type="number" step="any" class="field" :id="'criterion_max_' + index"
                               :name="'criteria[' + index + '][max_value]'" x-model="criterion.max_value" placeholder="8.5">
                    </div>

                    <div class="sm:col-span-3">
                        <label class="field-label" :for="'criterion_help_' + index">Help text</label>
                        <input type="text" class="field" :id="'criterion_help_' + index"
                               :name="'criteria[' + index + '][help_text]'" x-model="criterion.help_text"
                               placeholder="How to take the reading" autocomplete="off">
                    </div>

                    <div class="sm:col-span-3 flex items-center gap-2 pt-5">
                        <input type="checkbox" class="rounded border-surface-line text-brand-600"
                               :name="'criteria[' + index + '][is_mandatory]'" value="1"
                               :id="'criterion_mandatory_' + index"
                               :checked="criterion.is_mandatory"
                               @change="criterion.is_mandatory = $event.target.checked">
                        <label class="text-sm text-surface-ink" :for="'criterion_mandatory_' + index">Mandatory</label>
                    </div>
                </div>
            </div>
        </template>

        <button type="button" class="btn-secondary" @click="addCriterion()">
            <x-icon name="plus" :size="14" /> Add criterion
        </button>

        <x-input-error :messages="$errors->get('criteria')" class="mt-2" />
        @foreach ($errors->keys() as $key)
            @if (str_starts_with($key, 'criteria.'))
                <x-input-error :messages="$errors->get($key)" class="mt-1" />
            @endif
        @endforeach
    </x-card>

    <div class="mt-6 flex items-center gap-3">
        <button type="submit" class="btn-primary">{{ $editing ? 'Save standard' : 'Create standard' }}</button>
        <a href="{{ $editing ? route('quality.standards.show', $standard) : route('quality.standards.index') }}" class="btn-ghost">Cancel</a>
    </div>
</form>
