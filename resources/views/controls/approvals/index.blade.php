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
<x-app-layout title="Approvals queue">
    <x-page-header
        title="Approvals queue"
        subtitle="Review and sign off pending manager approvals across modules."
    >
        <x-slot name="actions">
            <button type="button" @click="$dispatch('open-notifications-modal')" class="btn-secondary">Notifications</button>
        </x-slot>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $key => $label)
            <a href="{{ route('approvals.index', array_filter(['status' => $key, 'q' => $term], fn ($value) => (string) $value !== '')) }}"
               @class(['btn-secondary py-1.5 text-xs', 'ring-2 ring-brand-500' => $status === $key])>
                {{ $label }}
            </a>
        @endforeach
    </div>

    <x-list-search :term="$term" :keep="['status' => $status]" placeholder="Search title, module or request number…" label="Search approval requests" />

    <x-card :pad="false">
        @if ($approvals->isEmpty() && $term !== '')
            <x-empty title="No approvals match '{{ $term }}'" description="Check the spelling, or clear the search to see every request." icon="search" />
        @elseif ($approvals->isEmpty())
            <x-empty title="No approval requests" description="Requests submitted for manager sign-off appear here." icon="check" />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Request #</th>
                        <th>Module</th>
                        <th>Title</th>
                        <th>Requested by</th>
                        <th>Status</th>
                        <th>Decision</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($approvals as $item)
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $item->request_number }}</td>
                            <td class="text-xs">{{ ucfirst($item->module) }}</td>
                            <td>
                                <div class="font-semibold text-surface-ink">{{ $item->title }}</div>
                                @if ($item->summary)
                                    <div class="text-xs text-surface-soft">{{ $item->summary }}</div>
                                @endif
                            </td>
                            <td class="text-xs text-surface-soft">
                                {{ $item->requester?->name ?? '—' }}
                                <div class="text-[11px]">{{ $item->requested_at?->format('d M Y H:i') }}</div>
                            </td>
                            <td>
                                <span @class([
                                    'pill',
                                    'pill-warning' => $item->status === 'pending',
                                    'pill-success' => $item->status === 'approved',
                                    'pill-danger' => $item->status === 'rejected',
                                    'pill-neutral' => $item->status === 'cancelled',
                                ])>{{ ucfirst($item->status) }}</span>
                            </td>
                            <td class="text-xs text-surface-soft">
                                @if ($item->decider)
                                    {{ $item->decider->name }}
                                    @if ($item->decision_reason)
                                        <div>{{ $item->decision_reason }}</div>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($item->status === 'pending')
                                    @can('approvals.approve')
                                        <div class="flex flex-wrap items-center gap-2">
                                            <form method="post" action="{{ route('approvals.approve', $item) }}"
                                                  data-confirm="Approve {{ $item->request_number }}?">
                                                @csrf
                                                <button type="submit" class="btn-primary py-1 text-xs">Approve</button>
                                            </form>
                                            <form method="post" action="{{ route('approvals.reject', $item) }}" class="flex items-center gap-1"
                                                  data-confirm="Reject {{ $item->request_number }}?">
                                                @csrf
                                                <input type="text" name="reason" class="field max-w-[9rem] py-1 text-xs"
                                                       placeholder="Reject reason" required aria-label="Rejection reason">
                                                <button type="submit" class="btn-secondary py-1 text-xs text-rose-600 dark:text-rose-400">Reject</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-xs text-surface-soft">View only</span>
                                    @endcan
                                @else
                                    <span class="text-xs text-surface-soft">Closed</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (method_exists($approvals, 'links'))
                <div class="border-t border-surface-line px-4 py-3">{{ $approvals->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
