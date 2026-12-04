<x-app-layout title="Product types">
    <x-page-header
        title="Product types"
        subtitle="Top-level classification for your catalogue — Fabric, Yarn, Garments, Dyes & Chemicals, Machinery Spares."
    >
        <x-slot name="actions">
            @can('masters.create')
                <a href="{{ route('masters.product-types.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New product type
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search product types">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('masters.product-types.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($productTypes->isEmpty())
            <x-empty
                title="No product types yet"
                description="Product types group categories and products inside the active company."
                icon="tag"
            >
                <x-slot name="action">
                    @can('masters.create')
                        <a href="{{ route('masters.product-types.create') }}" class="btn-primary">New product type</a>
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
                        <th>Description</th>
                        <th class="text-right">Categories</th>
                        <th class="text-right">Products</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($productTypes as $productType)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $productType->code }}</td>
                            <td class="font-semibold">{{ $productType->name }}</td>
                            <td class="text-surface-soft">{{ $productType->description ?: '—' }}</td>
                            <td class="num">{{ $productType->categories_count }}</td>
                            <td class="num">{{ $productType->products_count }}</td>
                            <td>
                                @if ($productType->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('masters.update')
                                        <a href="{{ route('masters.product-types.edit', $productType) }}" class="btn-ghost">Edit</a>
                                    @endcan
                                    @can('masters.delete')
                                        <form method="post" action="{{ route('masters.product-types.destroy', $productType) }}"
                                              onsubmit="return confirm('Delete product type {{ $productType->name }}?')">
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
                {{ $productTypes->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
