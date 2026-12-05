@php($godown = $godown ?? null)

<x-card title="Godown details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Code" name="code" :value="$godown?->code" required placeholder="GW1"
                      hint="Uppercase, unique inside this company." />

        <x-text-field label="Name" name="name" :value="$godown?->name" required placeholder="Main Store"
                      hint="A godown is a warehouse/store — the root of every stock address." />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$godown ? $godown->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save godown</button>
        <a href="{{ route('inventory.godowns.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
