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
<x-app-layout title="Categories">
    <x-page-header
        title="Categories"
        subtitle="Multi-level hierarchy under each product type (e.g. Fibre → Cotton → Combed)."
    >
        <x-slot name="actions">
            @can('masters.create')
                <a href="{{ route('masters.categories.create') }}"
                   data-modal-form
                   data-modal-title="New category"
                   data-modal-subtitle="Categories form a tree inside one product type."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New category
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field w-full py-1.5 sm:w-64" aria-label="Search categories">

                <select name="product_type_id" class="field w-full py-1.5 sm:w-52" aria-label="Filter by product type">
                    <option value="">All product types</option>
                    @foreach ($productTypes as $type)
                        <option value="{{ $type->id }}" @selected((string) request('product_type_id') === (string) $type->id)>
                            {{ $type->name }} ({{ $type->code }})
                        </option>
                    @endforeach
                </select>

                <button type="submit" class="btn-secondary">Filter</button>
                @if (request('q') || request('product_type_id'))
                    <a href="{{ route('masters.categories.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($categories->isEmpty())
            <x-empty
                title="No categories yet"
                description="Organise products into nested categories inside a product type."
                icon="grid"
            >
                <x-slot name="action">
                    @can('masters.create')
                        <a href="{{ route('masters.categories.create') }}"
                           data-modal-form
                           data-modal-title="New category"
                           data-modal-subtitle="Categories form a tree inside one product type."
                           class="btn-primary">New category</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Category path</th>
                        <th>Product type</th>
                        <th class="text-right">Products</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $category->code }}</td>
                            <td>
                                <span class="font-semibold">{{ $categoryPaths[$category->id] ?? $category->name }}</span>
                                @if ($category->description)
                                    <span class="block text-xs text-surface-soft">{{ $category->description }}</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">{{ $category->productType?->name ?: '—' }}</td>
                            <td class="num">{{ $category->products_count }}</td>
                            <td>
                                @if ($category->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('masters.update')
                                        <a href="{{ route('masters.categories.edit', $category) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $category->name }}"
                                           data-modal-subtitle="Re-parenting cannot create a loop with sub-categories."
                                           title="Edit {{ $category->name }}"
                                           aria-label="Edit {{ $category->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('masters.delete')
                                        <form method="post" action="{{ route('masters.categories.destroy', $category) }}"
                                              data-confirm="Delete category {{ $category->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $category->name }}"
                                                    aria-label="Delete {{ $category->name }}"
                                                    class="btn-icon-danger">
                                                <x-icon name="trash" :size="16" />
                                            </button>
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
                {{ $categories->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
