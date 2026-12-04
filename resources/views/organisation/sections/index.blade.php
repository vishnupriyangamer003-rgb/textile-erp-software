<x-app-layout title="Sections">
    <x-page-header
        title="Sections"
        subtitle="The finest organisation unit — warp, weft, inspection bays — used for work allocation and WIP reporting."
    >
        <x-slot name="actions">
            @can('organisation.create')
                <a href="{{ route('organisation.sections.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New section
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('organisation._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search sections">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('organisation.sections.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($sections->isEmpty())
            <x-empty
                title="No sections yet"
                description="Sections split a department into workable areas for routing and WIP tracking."
                icon="grid"
            >
                <x-slot name="action">
                    @can('organisation.create')
                        <a href="{{ route('organisation.sections.create') }}" class="btn-primary">New section</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($sections as $section)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $section->code }}</td>
                            <td class="font-semibold">{{ $section->name }}</td>
                            <td class="text-surface-soft">{{ $section->department?->name ?: '—' }}</td>
                            <td>
                                @if ($section->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('organisation.update')
                                        <a href="{{ route('organisation.sections.edit', $section) }}" class="btn-ghost">Edit</a>
                                    @endcan
                                    @can('organisation.delete')
                                        <form method="post" action="{{ route('organisation.sections.destroy', $section) }}"
                                              onsubmit="return confirm('Delete section {{ $section->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-ghost text-rose-600 hover:text-rose-700">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $sections->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
