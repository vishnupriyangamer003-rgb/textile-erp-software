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
<div class="grid gap-6 lg:grid-cols-2">
    {{-- Extra Sidebar Menus --}}
    <x-card title="Extra Sidebar Menus">
        <form method="POST" action="{{ route('superadmin.studio.menus.store', $company) }}" class="space-y-4">
            @csrf

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="menu_group_label">Sidebar Section</label>
                    <input id="menu_group_label" name="group_label" type="text" class="field" required
                           value="{{ old('group_label', 'Custom') }}" placeholder="e.g. Mill Extensions">
                </div>
                <div>
                    <label class="label" for="menu_label">Menu Label</label>
                    <input id="menu_label" name="label" type="text" class="field" required
                           value="{{ old('label') }}" placeholder="e.g. Yarn Catalog">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="menu_target_url">Target URL (relative or https://)</label>
                    <input id="menu_target_url" name="target_url" type="text" class="field" required
                           value="{{ old('target_url') }}" placeholder="/masters/products">
                </div>
                <div>
                    <label class="label" for="menu_permission">Required Permission (optional)</label>
                    <input id="menu_permission" name="required_permission" type="text" class="field"
                           value="{{ old('required_permission') }}" placeholder="e.g. masters.view">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="menu_icon">Icon</label>
                    <select id="menu_icon" name="icon" class="field">
                        @foreach (['grid', 'box', 'tag', 'clipboard', 'link', 'layers'] as $icon)
                            <option value="{{ $icon }}" @selected(old('icon', 'grid') === $icon)>{{ ucfirst($icon) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="menu_sort_order">Sort Order</label>
                    <input id="menu_sort_order" name="sort_order" type="number" min="0" class="field"
                           value="{{ old('sort_order', 10) }}">
                </div>
                <div>
                    <label class="label" for="menu_reason">Reason</label>
                    <input id="menu_reason" name="reason" type="text" class="field" required
                           placeholder="Add custom shortcut">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Add menu item</button>
            </div>
        </form>

        @if ($menus->isNotEmpty())
            <div class="mt-6 border-t border-surface-line pt-4">
                <div class="text-xs font-semibold uppercase tracking-wider text-surface-muted mb-2">Active Custom Menus</div>
                <div class="space-y-2">
                    @foreach ($menus as $menu)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-line bg-surface-soft px-3 py-2 text-xs">
                            <div>
                                <span class="font-semibold text-surface-ink">{{ $menu->label }}</span>
                                <span class="text-surface-muted">({{ $menu->group_label }})</span>
                                <span class="ml-1 font-mono text-surface-soft">→ {{ $menu->target_url }}</span>
                                @if ($menu->required_permission)
                                    <span class="ml-1 pill">{{ $menu->required_permission }}</span>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('superadmin.studio.menus.destroy', [$company, $menu]) }}" class="flex items-center gap-2">
                                @csrf
                                @method('DELETE')
                                <input name="reason" type="text" class="field !py-1 !text-xs w-36" required placeholder="Removal reason">
                                <button type="submit" class="btn-danger !py-1 !px-2 !text-xs">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-card>

    {{-- Custom Fields Builder --}}
    <x-card title="Custom Entity Fields (x_custom_fields)">
        <form method="POST" action="{{ route('superadmin.studio.fields.store', $company) }}" class="space-y-4">
            @csrf

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="field_entity_type">Entity Form</label>
                    <select id="field_entity_type" name="entity_type" class="field">
                        @foreach ($entityTypes as $key => $label)
                            <option value="{{ $key }}" @selected(old('entity_type', 'products') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="field_type">Field Type</label>
                    <select id="field_type" name="field_type" class="field">
                        @foreach ($fieldTypes as $type)
                            <option value="{{ $type }}" @selected(old('field_type', 'text') === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="field_label">Display Label</label>
                    <input id="field_label" name="field_label" type="text" class="field" required
                           value="{{ old('field_label') }}" placeholder="e.g. GSM Weight">
                </div>
                <div>
                    <label class="label" for="field_key">Field Key (snake_case)</label>
                    <input id="field_key" name="field_key" type="text" class="field" required
                           value="{{ old('field_key') }}" placeholder="e.g. gsm_weight">
                </div>
            </div>

            <div>
                <label class="label" for="field_options_text">Select Options (comma-separated, for Select type only)</label>
                <input id="field_options_text" name="options_text" type="text" class="field"
                       value="{{ old('options_text') }}" placeholder="e.g. Combed, Carded, Open-End">
            </div>

            <div class="flex flex-wrap items-center gap-6">
                <label class="inline-flex items-center gap-2 text-sm text-surface-ink">
                    <input type="checkbox" name="is_required" value="1" class="rounded border-surface-line" @checked(old('is_required'))>
                    Required field
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-surface-ink">
                    <input type="checkbox" name="show_in_table" value="1" class="rounded border-surface-line" @checked(old('show_in_table'))>
                    Show in table summary
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="field_sort_order">Sort Order</label>
                    <input id="field_sort_order" name="sort_order" type="number" min="0" class="field"
                           value="{{ old('sort_order', 10) }}">
                </div>
                <div>
                    <label class="label" for="field_reason">Reason</label>
                    <input id="field_reason" name="reason" type="text" class="field" required
                           placeholder="e.g. Add GSM attribute to products">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Add custom field</button>
            </div>
        </form>

        @if ($fields->isNotEmpty())
            <div class="mt-6 border-t border-surface-line pt-4">
                <div class="text-xs font-semibold uppercase tracking-wider text-surface-muted mb-2">Active Custom Fields</div>
                <div class="space-y-2">
                    @foreach ($fields as $field)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-line bg-surface-soft px-3 py-2 text-xs">
                            <div>
                                <span class="font-semibold text-surface-ink">{{ $field->field_label }}</span>
                                <span class="font-mono text-surface-muted">({{ $field->entity_type }}.{{ $field->field_key }})</span>
                                <span class="ml-1 pill">{{ $field->field_type }}</span>
                                @if ($field->is_required)
                                    <span class="ml-1 pill pill-warning">Required</span>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('superadmin.studio.fields.destroy', [$company, $field]) }}" class="flex items-center gap-2">
                                @csrf
                                @method('DELETE')
                                <input name="reason" type="text" class="field !py-1 !text-xs w-36" required placeholder="Removal reason">
                                <button type="submit" class="btn-danger !py-1 !px-2 !text-xs">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-card>
</div>
