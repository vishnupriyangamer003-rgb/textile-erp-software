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
<x-app-layout title="Reports & KPI dashboards">
    <x-page-header
        title="Reports & KPI dashboards"
        subtitle="Five live KPI cards and ten operational reports matching your stock and production ledgers — export to CSV or printable PDF anytime."
    />

    <x-list-search :term="$term" placeholder="Search reports by name, group or description…" label="Search reports" />

    @if ($kpis !== [])
        <div class="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            @foreach ($kpis as $kpi)
                <x-card :title="$kpi['title']">
                    <dl class="space-y-2 text-sm">
                        @foreach ($kpi['metrics'] as $metric)
                            <div class="flex items-baseline justify-between gap-2">
                                <dt class="text-surface-soft">{{ $metric['label'] }}</dt>
                                <dd class="font-mono font-semibold text-surface-ink">{{ $metric['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-card>
            @endforeach
        </div>
    @endif

    <x-card :pad="false" :title="$catalog->count().' Operational Report'.($catalog->count() === 1 ? '' : 's')">
        @if ($catalog->isEmpty())
            <x-empty
                title="No reports match '{{ $term }}'"
                description="Check the spelling, or clear the search to see the full catalogue."
                icon="search"
            />
        @else
        <div class="overflow-x-auto">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Group</th>
                    <th>Report</th>
                    <th>Description</th>
                    <th>Open</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($catalog as $key => $meta)
                    <tr>
                        <td><span class="pill pill-neutral">{{ $meta['group'] }}</span></td>
                        <td class="font-semibold">{{ $meta['title'] }}</td>
                        <td class="text-xs text-surface-soft">{{ $meta['description'] }}</td>
                        <td>
                            <a href="{{ route('reports.show', $key) }}" class="btn-secondary py-1 text-xs">View report</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-card>

    @if ($exports->isNotEmpty())
        <x-card title="Recent export jobs" class="mt-6" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Report</th>
                        <th>Format</th>
                        <th>Rows</th>
                        <th>Status</th>
                        <th>Download</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($exports as $job)
                        <tr>
                            <td class="font-mono text-xs">#{{ $job->id }}</td>
                            <td class="text-xs font-semibold">{{ $catalog[$job->report_key]['title'] ?? $job->report_key }}</td>
                            <td class="font-mono text-xs uppercase">{{ $job->format }}</td>
                            <td class="font-mono text-xs">{{ $job->row_count }}</td>
                            <td>
                                <span @class([
                                    'pill',
                                    'pill-success' => $job->status === 'completed',
                                    'pill-warning' => in_array($job->status, ['queued', 'processing'], true),
                                    'pill-danger' => $job->status === 'failed',
                                ])>{{ ucfirst($job->status) }}</span>
                            </td>
                            <td>
                                @if ($job->status === 'completed')
                                    @can('reports.export')
                                        <a href="{{ route('reports.exports.download', $job) }}" class="btn-secondary py-1 text-xs">Download</a>
                                    @endcan
                                @else
                                    <span class="text-xs text-surface-soft">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</x-app-layout>
