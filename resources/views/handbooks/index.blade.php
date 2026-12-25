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
<x-app-layout title="Training Sandbox & Role Handbooks">
    <x-page-header
        title="Training Sandbox & Role Handbooks"
        subtitle="Printable 1-page cheat-sheets for every mill role, plus a safe walkthrough of sample demo records."
    >
        <x-slot name="actions">
            <button type="button" onclick="window.print()" class="btn-primary">Print handbooks</button>
            <a href="{{ route('onboarding.index') }}" class="btn-secondary">Setup wizard</a>
        </x-slot>
    </x-page-header>

    <div class="rounded-xl border border-sky-300/60 bg-sky-50/70 p-4 text-sm dark:border-sky-800/60 dark:bg-sky-950/30">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="font-semibold text-surface-ink">Safe Training Sandbox Walkthrough</div>
                <p class="mt-0.5 text-xs text-surface-soft">
                    Explore the sample mill flow (<code class="font-mono">PO-000001</code> → <code class="font-mono">GRN-000001</code> → <code class="font-mono">INS-000001</code> → <code class="font-mono">MO-000001</code> → <code class="font-mono">SO-000001</code>) using the Shop-Floor Console or Global Search (<code class="font-mono">Ctrl+K</code>). Read-only views never mutate stock.
                </p>
            </div>
            <a href="{{ route('floor.index') }}" class="btn-secondary">Open shop-floor console</a>
        </div>
    </div>

    <div class="mt-4">
        <x-list-search :term="$term" placeholder="Search role, step, or screen…" label="Search role handbooks" />
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($handbooks as $card)
            <x-card :title="$card['role']" class="break-inside-avoid">
                <p class="text-xs text-surface-soft">{{ $card['tagline'] }}</p>

                <ol class="mt-3 list-decimal space-y-1.5 pl-4 text-sm text-surface-ink">
                    @foreach ($card['steps'] as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>

                <div class="mt-3 flex flex-wrap gap-1.5 border-t border-surface-line pt-3">
                    @foreach ($card['screens'] as $screen)
                        <span class="pill pill-neutral">{{ $screen }}</span>
                    @endforeach
                </div>
            </x-card>
        @endforeach
    </div>
</x-app-layout>
