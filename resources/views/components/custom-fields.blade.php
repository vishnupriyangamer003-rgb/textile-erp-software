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
@props(['entityType', 'entityId' => null])

@php
    $companyId = app(\App\Support\CurrentCompany::class)->id();
    $studioResolver = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class);
    $customFields = $companyId ? $studioResolver->fieldsFor($companyId, $entityType) : [];
    $customValues = ($companyId && $entityId) ? $studioResolver->valuesFor($companyId, $entityType, (int) $entityId) : [];
@endphp

@if (! empty($customFields))
    <div class="mt-6 border-t border-surface-line pt-5">
        <div class="mb-4 text-xs font-bold uppercase tracking-wider text-surface-muted">Custom Fields</div>
        <div class="grid gap-5 sm:grid-cols-2">
            @foreach ($customFields as $field)
                @php
                    $key = $field['field_key'];
                    $inputName = "custom_fields[{$key}]";
                    $errorKey = "custom_fields.{$key}";
                    $val = old($errorKey, $customValues[$key] ?? '');
                @endphp

                <div>
                    @if ($field['field_type'] === 'checkbox')
                        <label class="inline-flex items-center gap-2 pt-6 text-sm text-surface-ink">
                            <input type="hidden" name="{{ $inputName }}" value="0">
                            <input type="checkbox" name="{{ $inputName }}" value="1"
                                   class="rounded border-surface-line"
                                   @checked((string) $val === '1' || $val === true)>
                            <span>{{ $field['field_label'] }}</span>
                        </label>
                    @elseif ($field['field_type'] === 'select')
                        <label for="cf_{{ $key }}" class="field-label">
                            @if ($field['is_required'])<span class="text-rose-500">*</span>@endif
                            {{ $field['field_label'] }}
                        </label>
                        <select id="cf_{{ $key }}" name="{{ $inputName }}" class="field" @required($field['is_required'])>
                            <option value="">Select…</option>
                            @foreach (($field['options'] ?? []) as $option)
                                <option value="{{ $option }}" @selected((string) $val === (string) $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @else
                        @php
                            $inputType = match ($field['field_type']) {
                                'number', 'decimal' => 'number',
                                'date' => 'date',
                                default => 'text',
                            };
                        @endphp
                        <label for="cf_{{ $key }}" class="field-label">
                            @if ($field['is_required'])<span class="text-rose-500">*</span>@endif
                            {{ $field['field_label'] }}
                        </label>
                        <input id="cf_{{ $key }}"
                               name="{{ $inputName }}"
                               type="{{ $inputType }}"
                               @if ($field['field_type'] === 'decimal') step="any" @endif
                               value="{{ $val }}"
                               class="field"
                               @required($field['is_required'])>
                    @endif

                    <x-input-error :messages="$errors->get($errorKey)" class="mt-1" />
                </div>
            @endforeach
        </div>
    </div>
@endif
