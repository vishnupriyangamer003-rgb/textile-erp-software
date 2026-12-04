@php($department = $department ?? null)

<x-card title="Department details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-select-field label="Branch" name="branch_id" :options="$branches" required
                        :value="$department?->branch_id"
                        placeholder="Select a branch…"
                        hint="Only branches of the active company are listed." />

        <x-text-field label="Code" name="code" :value="$department?->code" required placeholder="DYE"
                      hint="Unique inside this company. Stored uppercase." />

        <x-text-field label="Name" name="name" :value="$department?->name" required placeholder="Dyeing" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$department ? $department->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save department</button>
        <a href="{{ route('organisation.departments.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
