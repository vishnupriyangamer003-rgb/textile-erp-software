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
<x-app-layout title="Roles, sequences & attachments">
    <x-page-header
        title="Roles, permissions & controls"
        subtitle="Inspect RBAC roles, configure document numbering sequences, and manage detached files."
    />

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Roles & permissions ({{ $roles->count() }} roles)" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Role</th>
                        <th>Permissions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td class="font-semibold">{{ $role->name }}</td>
                            <td class="text-xs text-surface-soft">
                                {{ $role->name === 'super-admin' ? 'All permissions (Gate::before)' : $role->permissions->pluck('name')->implode(', ') }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Document sequences" :pad="false">
            @if ($sequences->isEmpty())
                <x-empty title="No sequences yet" description="Sequences are created automatically when documents are numbered." icon="key" />
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>Type</th>
                            <th>Prefix</th>
                            <th>Next #</th>
                            <th>Pad</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($sequences as $seq)
                            <tr>
                                <td class="font-mono text-xs">{{ $seq->document_type }}</td>
                                <td>
                                    <form id="seq-{{ $seq->id }}" method="post" action="{{ route('settings.sequences.update', $seq) }}">
                                        @csrf
                                        @method('PUT')
                                    </form>
                                    <input form="seq-{{ $seq->id }}" type="text" name="prefix" value="{{ $seq->prefix }}" aria-label="Prefix for {{ $seq->document_type }}" class="field max-w-[6rem] py-1 text-xs" required>
                                </td>
                                <td>
                                    <input form="seq-{{ $seq->id }}" type="number" name="next_number" value="{{ $seq->next_number }}" min="1" aria-label="Next number for {{ $seq->document_type }}" class="field max-w-[5rem] py-1 text-xs" required>
                                </td>
                                <td>
                                    <input form="seq-{{ $seq->id }}" type="number" name="padding" value="{{ $seq->padding }}" min="1" max="12" aria-label="Padding digits for {{ $seq->document_type }}" class="field max-w-[4rem] py-1 text-xs" required>
                                    <input form="seq-{{ $seq->id }}" type="hidden" name="is_active" value="1">
                                </td>
                                <td>
                                    @can('settings.update')
                                        <button form="seq-{{ $seq->id }}" type="submit" class="btn-secondary py-1 text-xs">Save</button>
                                    @else
                                        <span class="text-xs text-surface-soft">View only</span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <x-card title="Centralized attachments (active & detached)" class="mt-6" :pad="false">
        @if ($attachments->isEmpty())
            <x-empty title="No attachments uploaded" description="Files attached via drag-and-drop across modules appear here." icon="box" />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>File</th>
                        <th>Target</th>
                        <th>Size</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($attachments as $att)
                        <tr>
                            <td class="font-semibold">{{ $att->original_name }}</td>
                            <td class="font-mono text-xs text-surface-soft">{{ $att->attachable_type }} #{{ $att->attachable_id }}</td>
                            <td class="text-xs text-surface-soft">{{ $att->humanSize() }}</td>
                            <td>
                                <span @class(['pill', 'pill-success' => ! $att->trashed(), 'pill-neutral' => $att->trashed()])>
                                    {{ $att->trashed() ? 'Detached' : 'Active' }}
                                </span>
                            </td>
                            <td>
                                @can('settings.update')
                                    @if ($att->trashed())
                                        <form method="post" action="{{ route('settings.attachments.restore', $att->id) }}">
                                            @csrf
                                            <button type="submit" class="btn-secondary py-1 text-xs">Restore</button>
                                        </form>
                                    @else
                                        <form method="post" action="{{ route('settings.attachments.destroy', $att) }}"
                                              data-confirm="Detach {{ $att->original_name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-secondary py-1 text-xs text-rose-600 dark:text-rose-400">Detach</button>
                                        </form>
                                    @endif
                                @else
                                    <span class="text-xs text-surface-soft">View only</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
