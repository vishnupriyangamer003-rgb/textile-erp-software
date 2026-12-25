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
<x-app-layout title="Audit log">
    <x-page-header
        title="Audit log"
        subtitle="Every create, update, delete and governance override, in order."
    />

    <form method="get" action="{{ route('audit.index') }}" class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" name="q" value="{{ $term }}" aria-label="Filter by entity or action" class="field max-w-xs" placeholder="Filter entity or action…">
        <select name="action" aria-label="Filter by action type" class="field max-w-[12rem]">
            <option value="">All actions</option>
            @foreach (['created', 'updated', 'deleted', 'destination_overridden'] as $opt)
                <option value="{{ $opt }}" @selected($action === $opt)>{{ $opt }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
    </form>

    <x-card :pad="false">
        @if ($logs->isEmpty())
            <x-empty title="No audit events" description="Business-relevant model changes appear here automatically." icon="history" />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>At</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>Actor</th>
                        <th>Changed keys</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="font-mono text-xs">{{ $log->id }}</td>
                            <td class="text-xs text-surface-soft">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                            <td><span class="pill pill-neutral">{{ $log->action }}</span></td>
                            <td class="font-mono text-xs">{{ $log->auditable_type }} #{{ $log->auditable_id }}</td>
                            <td class="text-xs">{{ $log->user?->name ?? 'System' }}</td>
                            <td class="font-mono text-xs text-surface-soft">
                                {{ is_array($log->changed) && $log->changed !== [] ? implode(', ', $log->changed) : '—' }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (method_exists($logs, 'links'))
                <div class="border-t border-surface-line px-4 py-3">{{ $logs->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
