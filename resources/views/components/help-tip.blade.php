@props([
    'term',
    'meaning' => null,
])

@php
    // Phase 33.3: fall back to the shared glossary so wording lives in one place.
    $meaning ??= config('textile-terms.'.str($term)->slug()->toString());
@endphp

<span x-data="{ open: false }" class="relative inline-flex items-center">
    <button
        type="button"
        @click="open = !open"
        @click.outside="open = false"
        class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-surface-line bg-surface-muted text-[10px] font-bold text-surface-soft hover:text-surface-ink"
        aria-label="Explain {{ $term }}"
        title="{{ $meaning }}"
    >?</button>

    <span
        x-show="open"
        x-cloak
        class="absolute bottom-full left-1/2 z-30 mb-2 w-60 -translate-x-1/2 rounded-lg border border-surface-line bg-surface-card p-2.5 text-xs font-normal text-surface-ink shadow-pop"
    >
        <strong class="block font-semibold">{{ $term }}</strong>
        <span class="mt-0.5 block text-surface-soft">{{ $meaning }}</span>
    </span>
</span>
