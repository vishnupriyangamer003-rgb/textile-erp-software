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
<x-app-layout title="Attributes">
    <x-page-header
        title="Product attributes"
        subtitle="Typed fields (text, numbers, measurements, dropdowns, multiselects, booleans, dates) plus variant-defining axes."
    >
        <x-slot name="actions">
            @can('masters.create')
                <a href="{{ route('masters.attributes.create') }}"
                   data-modal-form
                   data-modal-title="New attribute"
                   data-modal-subtitle="Typed attributes are validated across products and variants."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New attribute
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search attributes">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('masters.attributes.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($attributes->isEmpty())
            <x-empty
                title="No attributes yet"
                description="Define typed attributes such as Colour, Size, GSM, Width or Launch Date for products and variants."
                icon="sliders"
            >
                <x-slot name="action">
                    @can('masters.create')
                        <a href="{{ route('masters.attributes.create') }}"
                           data-modal-form
                           data-modal-title="New attribute"
                           data-modal-subtitle="Typed attributes are validated across products and variants."
                           class="btn-primary">New attribute</a>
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
                        <th>Type</th>
                        <th>Flags</th>
                        <th class="text-right">Options</th>
                        <th class="text-right">Products</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($attributes as $attribute)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $attribute->code }}</td>
                            <td>
                                <span class="font-semibold">{{ $attribute->name }}</span>
                                @if ($attribute->description)
                                    <span class="block text-xs text-surface-soft">{{ $attribute->description }}</span>
                                @endif
                            </td>
                            <td>
                                <span class="pill pill-info">{{ $attribute->data_type }}</span>
                                @if ($attribute->unit_hint)
                                    <span class="ms-1 text-xs text-surface-soft">({{ $attribute->unit_hint }})</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1">
                                    @if ($attribute->is_variant)
                                        <span class="pill pill-warning">Variant</span>
                                    @endif
                                    @if ($attribute->is_required)
                                        <span class="pill pill-danger">Required</span>
                                    @endif
                                    @if ($attribute->is_filterable)
                                        <span class="pill pill-neutral">Filterable</span>
                                    @endif
                                    @if (! $attribute->is_variant && ! $attribute->is_required && ! $attribute->is_filterable)
                                        <span class="text-xs text-surface-soft">—</span>
                                    @endif
                                </div>
                            </td>
                            <td class="num">{{ $attribute->usesOptions() ? $attribute->options_count : '—' }}</td>
                            <td class="num">{{ $attribute->product_attribute_values_count }}</td>
                            <td>
                                @if ($attribute->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('masters.update')
                                        <a href="{{ route('masters.attributes.edit', $attribute) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $attribute->name }}"
                                           data-modal-subtitle="Attributes with stored values must be deactivated instead of deleted."
                                           title="Edit {{ $attribute->name }}"
                                           aria-label="Edit {{ $attribute->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('masters.delete')
                                        <form method="post" action="{{ route('masters.attributes.destroy', $attribute) }}"
                                              data-confirm="Delete attribute {{ $attribute->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $attribute->name }}"
                                                    aria-label="Delete {{ $attribute->name }}"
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
                {{ $attributes->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
