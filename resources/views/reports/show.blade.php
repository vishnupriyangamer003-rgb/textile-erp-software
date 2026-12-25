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
<x-app-layout :title="$report['title']">
    <x-page-header
        :title="$report['title']"
        :subtitle="$report['description']"
    >
        <x-slot name="actions">
            <a href="{{ route('reports.index') }}" class="btn-secondary">All reports</a>
        </x-slot>
    </x-page-header>

    <x-next-action
        message="Narrow the numbers with the search box and date filters below, then use Export to download exactly what is on screen."
        tone="info"
    />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <form method="get" action="{{ route('reports.show', $report['key']) }}" class="flex items-center gap-2">
            <input type="text" name="q" value="{{ $q }}" class="field max-w-xs" placeholder="Search…" aria-label="Search within this report">
            <button type="submit" class="btn-secondary">Filter</button>
        </form>

        @can('reports.export')
            <div class="flex items-center gap-2">
                <form method="post" action="{{ route('reports.export', $report['key']) }}">
                    @csrf
                    <input type="hidden" name="format" value="csv">
                    <input type="hidden" name="q" value="{{ $q }}">
                    <button type="submit" class="btn-secondary">Queue CSV export</button>
                </form>
                <form method="post" action="{{ route('reports.export', $report['key']) }}">
                    @csrf
                    <input type="hidden" name="format" value="pdf">
                    <input type="hidden" name="q" value="{{ $q }}">
                    <button type="submit" class="btn-secondary">Queue printable PDF</button>
                </form>
            </div>
        @endcan
    </div>

    @if (! empty($report['totals']))
        <div class="mb-4 flex flex-wrap gap-3">
            @foreach ($report['totals'] as $label => $val)
                <div class="rounded-lg border border-surface-line bg-surface-card px-4 py-2 text-sm">
                    <span class="text-surface-soft">{{ $label }}:</span>
                    <span class="ml-1 font-mono font-semibold text-surface-ink">{{ $val }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <x-card :pad="false">
        @if (empty($report['rows']))
            <x-empty title="No rows matched" description="Try clearing the search filter or seeding demo data." icon="chart" />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        @foreach ($report['columns'] as $col)
                            <th>{{ $col }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($report['rows'] as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td class="text-xs">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    @if ($exports->isNotEmpty())
        <x-card title="Queued exports for this report" class="mt-6" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Format</th>
                        <th>Rows</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($exports as $job)
                        <tr>
                            <td class="font-mono text-xs">#{{ $job->id }}</td>
                            <td class="font-mono text-xs uppercase">{{ $job->format }}</td>
                            <td class="font-mono text-xs">{{ $job->row_count }}</td>
                            <td><span class="pill pill-neutral">{{ ucfirst($job->status) }}</span></td>
                            <td>
                                @if ($job->status === 'completed')
                                    @can('reports.export')
                                        <a href="{{ route('reports.exports.download', $job) }}" class="btn-secondary py-1 text-xs">Download</a>
                                    @endcan
                                @else
                                    —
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
