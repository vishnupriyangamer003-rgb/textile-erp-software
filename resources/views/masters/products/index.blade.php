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
<x-app-layout title="Products">
    <x-page-header
        title="Products"
        subtitle="Core goods master across yarn, fabric, garments, dyes and spares, with typed attributes and variants."
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('data-transfer.index', ['entity' => 'products']) }}" class="btn-secondary">
                    <x-icon name="upload" :size="16" /> Import / Export
                </a>
                @if ($productControls['allow_company_create'] ?? true)
                    @can('masters.create')
                        <a href="{{ route('masters.products.create') }}"
                           data-modal-form
                           data-modal-title="New product"
                           data-modal-subtitle="Products belong to the active company; variants can be generated after saving."
                           data-modal-size="4xl"
                           class="btn-primary">
                            <x-icon name="plus" :size="16" /> New product
                        </a>
                    @endcan
                @endif
            </div>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    @if (! ($productControls['allow_company_create'] ?? true) || ! ($productControls['allow_company_edit'] ?? true) || ! ($productControls['allow_company_delete'] ?? true))
        <div class="mb-4 rounded-xl border border-amber-300/60 bg-amber-50/70 px-4 py-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/30 dark:text-amber-200">
            Product catalog permissions are controlled by Platform Support
            @if (! empty($productControls['sku_prefix']))
                · Required SKU prefix: <span class="font-mono font-semibold">{{ $productControls['sku_prefix'] }}</span>
            @endif
        </div>
    @endif

    @php
        $hasFilters = request()->filled('q')
            || request()->filled('product_type_id')
            || request()->filled('category_id')
            || collect($attrFilters)->filter(fn ($v) => $v !== null && trim((string) $v) !== '')->isNotEmpty();
    @endphp

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, code or barcode…"
                           class="field w-full py-1.5 sm:w-64" aria-label="Search products">

                    <select name="product_type_id" class="field w-full py-1.5 sm:w-48" aria-label="Filter by product type">
                        <option value="">All product types</option>
                        @foreach ($productTypes as $type)
                            <option value="{{ $type->id }}" @selected((string) request('product_type_id') === (string) $type->id)>
                                {{ $type->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="category_id" class="field w-full py-1.5 sm:w-56" aria-label="Filter by category">
                        <option value="">All categories</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" @selected((string) request('category_id') === (string) $cat->id)>
                                {{ $categoryPaths[$cat->id] ?? $cat->name }}
                            </option>
                        @endforeach
                    </select>

                    <button type="submit" class="btn-secondary">Filter</button>
                    @if ($hasFilters)
                        <a href="{{ route('masters.products.index') }}" class="btn-ghost">Clear</a>
                    @endif
                </div>

                @if ($filterableAttributes->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <span class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Attributes:</span>
                        @foreach ($filterableAttributes as $attr)
                            @php($currentVal = (string) ($attrFilters[$attr->code] ?? ''))
                            @if ($attr->usesOptions())
                                <select name="attr[{{ $attr->code }}]" class="field w-auto py-1 text-xs"
                                        aria-label="Filter by {{ $attr->name }}">
                                    <option value="">{{ $attr->name }} (any)</option>
                                    @foreach ($attr->options as $opt)
                                        <option value="{{ $opt->value }}" @selected($currentVal === $opt->value)>
                                            {{ $attr->name }}: {{ $opt->value }}
                                        </option>
                                    @endforeach
                                </select>
                            @elseif ($attr->data_type === 'bool')
                                <select name="attr[{{ $attr->code }}]" class="field w-auto py-1 text-xs"
                                        aria-label="Filter by {{ $attr->name }}">
                                    <option value="">{{ $attr->name }} (any)</option>
                                    <option value="1" @selected($currentVal === '1')>{{ $attr->name }}: Yes</option>
                                    <option value="0" @selected($currentVal === '0')>{{ $attr->name }}: No</option>
                                </select>
                            @else
                                <input type="{{ $attr->isNumeric() ? 'number' : ($attr->data_type === 'date' ? 'date' : 'text') }}"
                                       @if ($attr->isNumeric()) step="any" @endif
                                       name="attr[{{ $attr->code }}]"
                                       value="{{ $currentVal }}"
                                       placeholder="{{ $attr->name }}{{ $attr->unit_hint ? ' ('.$attr->unit_hint.')' : '' }}"
                                       class="field w-36 py-1 text-xs"
                                       aria-label="Filter by {{ $attr->name }}">
                            @endif
                        @endforeach
                    </div>
                @endif
            </form>
        </div>

        @if ($products->isEmpty())
            <x-empty
                title="No products yet"
                description="Create your first product, assign typed attributes, and generate or manage its SKU variants."
                icon="box"
            >
                <x-slot name="action">
                    @if ($productControls['allow_company_create'] ?? true)
                        @can('masters.create')
                            <a href="{{ route('masters.products.create') }}"
                               data-modal-form
                               data-modal-title="New product"
                               data-modal-subtitle="Products belong to the active company; variants can be generated after saving."
                               data-modal-size="4xl"
                               class="btn-primary">New product</a>
                        @endcan
                    @endif
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Product type</th>
                        <th>Category</th>
                        <th class="text-right">Active variants</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $product->code }}</td>
                            <td>
                                <span class="font-semibold">{{ $product->name }}</span>
                                @if ($product->barcode)
                                    <span class="block font-mono text-xs text-surface-soft">Barcode: {{ $product->barcode }}</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">{{ $product->productType?->name ?: '—' }}</td>
                            <td class="text-surface-soft">
                                {{ $product->category_id ? ($categoryPaths[$product->category_id] ?? $product->category?->name) : '—' }}
                            </td>
                            <td class="num">{{ $product->variants_count }}</td>
                            <td>
                                @if ($product->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @if ($productControls['allow_company_edit'] ?? true)
                                        @can('masters.update')
                                            <a href="{{ route('masters.products.edit', $product) }}"
                                               data-modal-form
                                               data-modal-title="Edit {{ $product->name }}"
                                               data-modal-subtitle="Update specifications, sync combinations, or manage SKU variants."
                                               data-modal-size="5xl"
                                               title="Edit {{ $product->name }}"
                                               aria-label="Edit {{ $product->name }}"
                                               class="btn-icon">
                                                <x-icon name="pencil" :size="16" />
                                            </a>
                                        @endcan
                                    @endif
                                    @if ($productControls['allow_company_delete'] ?? true)
                                        @can('masters.delete')
                                            <form method="post" action="{{ route('masters.products.destroy', $product) }}"
                                                  data-confirm="Delete product {{ $product->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $product->name }}"
                                                        aria-label="Delete {{ $product->name }}"
                                                        class="btn-icon-danger">
                                                    <x-icon name="trash" :size="16" />
                                                </button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $products->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
