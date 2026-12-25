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
<x-app-layout :title="'Trace · '.$tree['subject']['code']">
    <x-page-header
        :title="'Yarn → Buyer Trace: '.$tree['subject']['code']"
        :subtitle="$tree['subject']['type'].' · '.$tree['subject']['title']"
    >
        <x-slot name="actions">
            <a href="{{ $tree['subject']['back_url'] }}" class="btn-secondary">Back to record</a>
        </x-slot>
    </x-page-header>

    <x-next-action
        message="Each card is one stage of the journey. Open any record to read its own history, or use Back to record to return to where you started."
        tone="info"
    />

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        This <x-help-tip term="Traceability" /> chain links every stage from yarn intake to the buyer — every code below opens that record's own history.
    </p>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($tree['stages'] as $stage)
            <x-card :title="$stage['label']">
                @if (empty($stage['nodes']))
                    <p class="text-xs text-surface-soft">No linked records in this stage yet.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach ($stage['nodes'] as $node)
                            <div class="rounded-lg border border-surface-line bg-surface-muted/40 p-3 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    @if ($node['url'])
                                        <a href="{{ $node['url'] }}" class="font-mono font-semibold text-brand-600 hover:underline">{{ $node['code'] }}</a>
                                    @else
                                        <span class="font-mono font-semibold text-surface-ink">{{ $node['code'] }}</span>
                                    @endif
                                    <span class="pill pill-neutral">{{ $node['status'] }}</span>
                                </div>
                                <div class="mt-1 text-xs font-medium text-surface-ink">{{ $node['title'] }}</div>
                                <div class="text-xs text-surface-soft">{{ $node['meta'] }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-card>
        @endforeach
    </div>
</x-app-layout>
