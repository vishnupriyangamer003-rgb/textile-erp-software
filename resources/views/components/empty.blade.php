@props(['title' => 'Nothing here yet', 'description' => null, 'icon' => 'inbox'])

<div {{ $attributes->merge(['class' => 'empty-state']) }}>
    <span class="animate-erp-float grid h-14 w-14 place-items-center rounded-full bg-surface-muted text-surface-soft">
        <x-icon :name="$icon" :size="26" />
    </span>

    <h3>{{ $title }}</h3>

    @if ($description)
        <p>{{ $description }}</p>
    @endif

    @isset($action)
        <div class="mt-1">
            {{ $action }}
        </div>
    @endisset
</div>
