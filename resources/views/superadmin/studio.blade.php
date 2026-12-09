<x-app-layout :title="'Software Studio · ' . $company->name">
    <x-page-header
        :title="'Software Studio · ' . $company->name"
        :subtitle="'Customise branding, extra sidebar menus, custom fields, and dashboard announcements for ' . $company->name . ' — every change is audited.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.templates.show', $company) }}" class="btn-primary">Print Templates</a>
                <a href="{{ route('superadmin.show', $company) }}" class="btn-secondary">Control plane</a>
                <a href="{{ route('superadmin.index') }}" class="btn-secondary">All companies</a>
            </div>
        </x-slot>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- 1. White-Label Branding --}}
        <x-card title="1. Tenant Branding & White-Label Theme (x_tenant_branding)">
            <form method="POST" action="{{ route('superadmin.studio.branding.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="display_name">Brand / Mill Display Name</label>
                        <input id="display_name" name="display_name" type="text" class="field"
                               value="{{ old('display_name', $studio['branding']['display_name'] ?? '') }}"
                               placeholder="e.g. Sri Lakshmi Mills ERP">
                    </div>
                    <div>
                        <label class="label" for="tagline">Subtitle / Tagline</label>
                        <input id="tagline" name="tagline" type="text" class="field"
                               value="{{ old('tagline', $studio['branding']['tagline'] ?? '') }}"
                               placeholder="e.g. Spinning & Dyeing Division">
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="primary_color">Primary Brand Color (hex)</label>
                        <input id="primary_color" name="primary_color" type="text" class="field"
                               value="{{ old('primary_color', $studio['branding']['primary_color'] ?? '') }}"
                               placeholder="#4f46e5">
                    </div>
                    <div>
                        <label class="label" for="accent_color">Accent Color (hex)</label>
                        <input id="accent_color" name="accent_color" type="text" class="field"
                               value="{{ old('accent_color', $studio['branding']['accent_color'] ?? '') }}"
                               placeholder="#0ea5e9">
                    </div>
                </div>

                <div>
                    <label class="label" for="footer_text">Custom Footer Text</label>
                    <input id="footer_text" name="footer_text" type="text" class="field"
                           value="{{ old('footer_text', $studio['branding']['footer_text'] ?? '') }}"
                           placeholder="e.g. © 2026 Sri Lakshmi Mills · Internal Operations Portal">
                </div>

                <div>
                    <label class="label" for="branding_reason">Reason for change</label>
                    <input id="branding_reason" name="reason" type="text" class="field" required
                           placeholder="e.g. Apply tenant white-label branding for Sri Lakshmi Mills">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Save branding</button>
                </div>
            </form>
        </x-card>

        {{-- 2. Extra Sidebar Menus --}}
        <x-card title="2. Extra Sidebar Menus (x_custom_menus)">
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

        {{-- 3. Custom Fields Builder --}}
        <x-card title="3. Custom Entity Fields (x_custom_fields)">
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

        {{-- 4. Dashboard Widgets --}}
        <x-card title="4. Dashboard Widgets & Announcements (x_dashboard_widgets)">
            <form method="POST" action="{{ route('superadmin.studio.widgets.store', $company) }}" class="space-y-4">
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="widget_title">Widget Title</label>
                        <input id="widget_title" name="title" type="text" class="field" required
                               value="{{ old('title') }}" placeholder="e.g. Q4 Cotton Dispatch Cutoff">
                    </div>
                    <div>
                        <label class="label" for="widget_tone">Visual Tone</label>
                        <select id="widget_tone" name="tone" class="field">
                            @foreach ($widgetTones as $tone)
                                <option value="{{ $tone }}" @selected(old('tone', 'info') === $tone)>{{ ucfirst($tone) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="label" for="widget_body">Message / Description</label>
                    <textarea id="widget_body" name="body" rows="2" class="field" required
                              placeholder="Short operational notice or quick guide for this company's staff.">{{ old('body') }}</textarea>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="widget_link_label">Action Button Label (optional)</label>
                        <input id="widget_link_label" name="link_label" type="text" class="field"
                               value="{{ old('link_label') }}" placeholder="e.g. Open Products">
                    </div>
                    <div>
                        <label class="label" for="widget_link_url">Action URL (optional)</label>
                        <input id="widget_link_url" name="link_url" type="text" class="field"
                               value="{{ old('link_url') }}" placeholder="/masters/products">
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="widget_sort_order">Sort Order</label>
                        <input id="widget_sort_order" name="sort_order" type="number" min="0" class="field"
                               value="{{ old('sort_order', 10) }}">
                    </div>
                    <div>
                        <label class="label" for="widget_reason">Reason</label>
                        <input id="widget_reason" name="reason" type="text" class="field" required
                               placeholder="e.g. Pin seasonal dispatch notice">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Add dashboard widget</button>
                </div>
            </form>

            @if ($widgets->isNotEmpty())
                <div class="mt-6 border-t border-surface-line pt-4">
                    <div class="text-xs font-semibold uppercase tracking-wider text-surface-muted mb-2">Active Dashboard Widgets</div>
                    <div class="space-y-2">
                        @foreach ($widgets as $widget)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-line bg-surface-soft px-3 py-2 text-xs">
                                <div>
                                    <span class="font-semibold text-surface-ink">{{ $widget->title }}</span>
                                    <span class="ml-1 pill">{{ $widget->tone }}</span>
                                    <div class="text-surface-soft mt-0.5">{{ \Illuminate\Support\Str::limit($widget->body, 90) }}</div>
                                </div>
                                <form method="POST" action="{{ route('superadmin.studio.widgets.destroy', [$company, $widget]) }}" class="flex items-center gap-2">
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

    {{-- 5. Studio Audit Trail --}}
    <div class="mt-6">
        <x-card title="Recent Software Studio Audit Trail (x_control_audits)">
            @if ($audits->isEmpty())
                <p class="text-sm text-surface-soft">No Studio changes recorded yet for {{ $company->name }}.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Section</th>
                                <th>Action</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($audits as $audit)
                                <tr>
                                    <td class="text-xs text-surface-soft whitespace-nowrap">{{ $audit->created_at?->format('Y-m-d H:i') }}</td>
                                    <td><span class="pill">{{ $audit->control_area }}</span></td>
                                    <td class="text-xs font-medium text-surface-ink">{{ $audit->action }}</td>
                                    <td class="text-xs text-surface-soft">{{ $audit->reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>
