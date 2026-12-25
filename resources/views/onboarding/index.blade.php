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
<x-app-layout title="First-Mill Setup Wizard">
    <x-page-header
        title="First-Mill Setup Wizard"
        subtitle="Track your active company's readiness in 5 simple steps — progress updates automatically from live database records."
    >
        <x-slot name="actions">
            <a href="{{ route('handbooks.index') }}" class="btn-secondary">Role handbooks</a>
            <a href="{{ route('dashboard') }}" class="btn-secondary">Back to dashboard</a>
        </x-slot>
    </x-page-header>

    <x-card>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="text-sm font-semibold text-surface-ink">
                    {{ $checklist['completed'] }} of {{ $checklist['total'] }} steps completed ({{ $checklist['percent'] }}%)
                </div>
                <p class="mt-0.5 text-xs text-surface-soft">
                    @if ($checklist['all_done'])
                        Your mill is ready for daily operations.
                    @elseif (! $hasCompany)
                        Create or select a company first to start tracking onboarding progress.
                    @else
                        Complete the remaining steps below to start running live mill orders.
                    @endif
                </p>
            </div>
            <span class="pill {{ $checklist['all_done'] ? 'pill-success' : 'pill-warn' }}">
                {{ $checklist['all_done'] ? 'Ready' : 'In setup' }}
            </span>
        </div>

        <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-surface-muted">
            <div class="h-full rounded-full bg-brand-600 transition-all" style="width: {{ $checklist['percent'] }}%"></div>
        </div>
    </x-card>

    <div class="mt-4">
        <x-list-search :term="$term" placeholder="Filter setup steps…" label="Search setup steps" />
    </div>

    @php
        $visibleSteps = $term === ''
            ? $checklist['steps']
            : array_values(array_filter(
                $checklist['steps'],
                fn (array $s): bool => str_contains(strtolower($s['title'].' '.$s['description']), strtolower($term)),
            ));
    @endphp

    <div class="space-y-3">
        @forelse ($visibleSteps as $step)
            <div class="rounded-xl border border-surface-line bg-surface-card p-4 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $step['done'] ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-surface-muted text-surface-soft' }}">
                            {{ $step['done'] ? '✓' : $step['number'] }}
                        </span>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-semibold text-surface-ink">{{ $step['number'] }}. {{ $step['title'] }}</h3>
                                <span class="pill {{ $step['done'] ? 'pill-success' : 'pill-neutral' }}">
                                    {{ $step['done'] ? 'Complete' : 'Pending' }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-surface-soft">{{ $step['description'] }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @foreach ($step['actions'] as $action)
                            @if ($action['permission'] === null || auth()->user()?->can($action['permission']))
                                <a href="{{ route($action['route']) }}" class="btn-secondary">{{ $action['label'] }}</a>
                            @endif
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <x-empty title="No matching setup steps" description="Clear the search filter to see all onboarding steps." icon="search" />
        @endforelse
    </div>
</x-app-layout>
