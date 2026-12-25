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
<x-app-layout title="Notifications">
    <x-page-header
        title="Notifications"
        subtitle="Alerts for pending approvals, completed exports, low stock, and quality holds."
    >
        <x-slot name="actions">
            <form method="post" action="{{ route('notifications.read_all') }}">
                @csrf
                <button type="submit" class="btn-secondary">Mark all read</button>
            </form>
        </x-slot>
    </x-page-header>

    <x-list-search :term="$term" placeholder="Search notification title or text…" label="Search notifications" />

    <x-card :pad="false">
        @if ($notifications->isEmpty() && $term !== '')
            <x-empty title="No notifications match '{{ $term }}'" description="Check the spelling, or clear the search to see every alert." icon="search" />
        @elseif ($notifications->isEmpty())
            <x-empty title="No notifications" description="You are all caught up." icon="check" />
        @else
            <ul class="divide-y divide-surface-line">
                @foreach ($notifications as $notif)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span @class(['pill', 'pill-warning' => $notif->read_at === null, 'pill-neutral' => $notif->read_at !== null])>
                                    {{ $notif->read_at === null ? 'Unread' : 'Read' }}
                                </span>
                                <span class="font-semibold text-surface-ink">{{ $notif->title }}</span>
                            </div>
                            @if ($notif->body)
                                <p class="mt-1 text-xs text-surface-soft">{{ $notif->body }}</p>
                            @endif
                            <p class="mt-1 text-[11px] text-surface-soft">{{ $notif->created_at?->format('d M Y H:i') }}</p>
                        </div>

                        <div class="flex items-center gap-2">
                            @if ($notif->action_url)
                                <a href="{{ $notif->action_url }}" class="btn-secondary py-1 text-xs">Open</a>
                            @endif
                            @if ($notif->read_at === null)
                                <form method="post" action="{{ route('notifications.read', $notif) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary py-1 text-xs">Mark read</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if (method_exists($notifications, 'links'))
                <div class="border-t border-surface-line px-4 py-3">{{ $notifications->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
