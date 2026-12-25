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
<x-app-layout title="Bulk Import & Export">
    <x-page-header
        title="Bulk Import & Export (Excel / CSV)"
        subtitle="Download ready-to-fill Excel (.xlsx) or CSV templates, upload bulk records, or export your company data anytime."
    />

    @if ($bulkResult = session('bulk_result'))
        <div class="mb-6 rounded-2xl border border-surface-line bg-surface-card p-4 shadow-sm">
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <span class="pill pill-success">Created: {{ $bulkResult['created'] }}</span>
                <span class="pill pill-neutral">Updated: {{ $bulkResult['updated'] }}</span>
                @if (! empty($bulkResult['errors']))
                    <span class="pill pill-warning">Row issues: {{ count($bulkResult['errors']) }}</span>
                @endif
            </div>
            @if (! empty($bulkResult['errors']))
                <ul class="mt-3 list-inside list-disc space-y-1 text-xs text-rose-600 dark:text-rose-400">
                    @foreach (array_slice($bulkResult['errors'], 0, 15) as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Left: Module selector --}}
        <x-card title="1. Choose Data Module">
            <div class="space-y-2">
                @foreach ($entities as $key => $meta)
                    <a href="{{ route('data-transfer.index', ['entity' => $key]) }}"
                       @class([
                           'block rounded-xl border p-3 transition',
                           'border-brand-500 bg-brand-50/70 dark:bg-brand-500/10' => $selectedEntity === $key,
                           'border-surface-line bg-surface-card hover:bg-surface-muted/60' => $selectedEntity !== $key,
                       ])>
                        <div class="text-sm font-semibold text-surface-ink">{{ $meta['label'] }}</div>
                        <div class="mt-0.5 text-xs text-surface-soft">{{ $meta['description'] }}</div>
                    </a>
                @endforeach
            </div>
        </x-card>

        {{-- Right: Export + Template + Import --}}
        @php($current = $entities[$selectedEntity])
        <div class="space-y-6 lg:col-span-2">
            <x-card :title="'2. Download Template or Export · ' . $current['label']">
                <p class="mb-4 text-xs text-surface-soft">
                    Columns: <span class="font-mono text-surface-ink">{{ implode(', ', $current['headers']) }}</span>
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('data-transfer.template', ['entity' => $selectedEntity, 'format' => 'xlsx']) }}"
                       class="btn-secondary">
                        <x-icon name="download" :size="16" /> Template (.xlsx)
                    </a>
                    <a href="{{ route('data-transfer.template', ['entity' => $selectedEntity, 'format' => 'csv']) }}"
                       class="btn-secondary">
                        <x-icon name="download" :size="16" /> Template (.csv)
                    </a>
                    @can('masters.view')
                        <a href="{{ route('data-transfer.export', ['entity' => $selectedEntity, 'format' => 'xlsx']) }}"
                           class="btn-primary">
                            <x-icon name="download" :size="16" /> Export {{ $current['label'] }} (.xlsx)
                        </a>
                        <a href="{{ route('data-transfer.export', ['entity' => $selectedEntity, 'format' => 'csv']) }}"
                           class="btn-secondary">
                            <x-icon name="download" :size="16" /> Export (.csv)
                        </a>
                    @endcan
                </div>
            </x-card>

            @can('masters.create')
                <x-card :title="'3. Upload Excel (.xlsx) or CSV to Import · ' . $current['label']">
                    <p class="mb-4 text-xs text-surface-soft">
                        Matching <strong>code</strong> rows are updated automatically; new codes are created inside your active company. Max file size: 5 MB.
                    </p>

                    <form method="POST"
                          action="{{ route('data-transfer.import', $selectedEntity) }}"
                          enctype="multipart/form-data"
                          class="space-y-4">
                        @csrf
                        <div>
                            <label class="field-label" for="bulk_import_file">Select .xlsx or .csv file</label>
                            <input id="bulk_import_file"
                                   name="file"
                                   type="file"
                                   accept=".xlsx,.csv,.txt"
                                   required
                                   class="field py-2">
                            <x-input-error :messages="$errors->get('file')" class="mt-1" />
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="btn-primary">
                                <x-icon name="upload" :size="16" /> Upload &amp; Import {{ $current['label'] }}
                            </button>
                        </div>
                    </form>
                </x-card>
            @endcan
        </div>
    </div>
</x-app-layout>
