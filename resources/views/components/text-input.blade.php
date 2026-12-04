@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-surface-line bg-surface-card text-surface-ink placeholder:text-surface-soft/70 focus:border-brand-500 focus:ring-brand-500/40 rounded-lg shadow-sm']) }}>
