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
<x-app-layout title="Search results">
    <x-page-header
        title="Global search"
        :subtitle="$term !== '' ? 'Results for “'.$term.'”' : 'Search across products, packages, purchase, quality, production, and sales.'"
    />

    <form method="get" action="{{ route('search') }}" class="mb-6 flex gap-3">
        <input type="search" name="q" value="{{ $term }}" class="field max-w-md" placeholder="Search products, rolls, PO-, GRN-, MO-, SO-…" autofocus>
        <button type="submit" class="btn-primary">Search</button>
    </form>

    <x-card :pad="false">
        @if ($results === [])
            <x-empty title="No matching records" description="Try another code, SKU, or document number." icon="search" />
        @else
            <ul class="divide-y divide-surface-line">
                @foreach ($results as $row)
                    <li class="flex items-center justify-between gap-4 px-5 py-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="pill pill-neutral">{{ $row['type'] }}</span>
                                <span class="font-mono text-xs font-bold text-surface-ink">{{ $row['code'] }}</span>
                                <span class="font-semibold text-surface-ink">{{ $row['title'] }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-surface-soft">{{ $row['subtitle'] }}</p>
                        </div>
                        <a href="{{ $row['url'] }}" class="btn-secondary py-1 text-xs">Open</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</x-app-layout>
