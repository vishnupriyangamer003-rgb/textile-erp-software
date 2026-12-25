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
<x-app-layout title="Trash & Restore">
    <x-page-header
        title="Trash & Restore"
        subtitle="Deleted records stay here for {{ $retentionDays }} days before auto-purge. Every permanent deletion saves a permanent JSON backup first.">
        <x-slot:actions>
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Back to dashboard</a>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('trash.index') }}"
           @class(['btn btn-sm', $filterType === '' ? 'btn-primary' : 'btn-secondary'])>
            All types
        </a>
        @foreach ($types as $typeKey => $meta)
            <a href="{{ route('trash.index', ['type' => $typeKey]) }}"
               @class(['btn btn-sm', $filterType === $typeKey ? 'btn-primary' : 'btn-secondary'])>
                {{ $meta['label'] }}
            </a>
        @endforeach
    </div>

    <x-card>
        @if ($items->isEmpty())
            <x-empty
                title="Trash is empty"
                message="No soft-deleted records match this filter for the active company." />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Record</th>
                            <th>Deleted by</th>
                            <th>Deleted at</th>
                            <th>Auto-purge eligible</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td>
                                    <span class="erp-badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                        {{ $item['type_label'] }}
                                    </span>
                                </td>
                                <td class="font-medium text-surface-ink">{{ $item['label'] }}</td>
                                <td class="text-surface-soft">{{ $item['deleted_by_name'] }}</td>
                                <td class="text-surface-soft">
                                    {{ $item['deleted_at']?->format('Y-m-d H:i') }}
                                    <span class="text-xs">({{ $item['deleted_at']?->diffForHumans() }})</span>
                                </td>
                                <td class="text-surface-soft">
                                    {{ $item['expires_at']?->format('Y-m-d') ?? '—' }}
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @can('settings.update')
                                            <form method="POST" action="{{ route('trash.restore', ['type' => $item['type'], 'id' => $item['id']]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-secondary">
                                                    Restore
                                                </button>
                                            </form>

                                            <form method="POST"
                                                  action="{{ route('trash.force-delete', ['type' => $item['type'], 'id' => $item['id']]) }}"
                                                  data-confirm="Permanently delete {{ $item['label'] }}? A permanent JSON backup will be saved first, and this record cannot be restored to the live table.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger">
                                                    Delete forever
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
