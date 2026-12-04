@php($section = $section ?? null)

<x-card title="Section details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-select-field label="Department" name="department_id" :options="$departments" required
                        :value="$section?->department_id"
                        placeholder="Select a department…"
                        hint="Only departments of the active company are listed." />

        <x-text-field label="Code" name="code" :value="$section?->code" required placeholder="WARP"
                      hint="Unique inside this company. Stored uppercase." />

        <x-text-field label="Name" name="name" :value="$section?->name" required placeholder="Warp section" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$section ? $section->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save section</button>
        <a href="{{ route('organisation.sections.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
