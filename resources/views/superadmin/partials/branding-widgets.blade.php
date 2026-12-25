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
    {{-- White-Label Branding --}}
    <x-card title="Tenant Branding & White-Label Theme (x_tenant_branding)">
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

    {{-- Dashboard Widgets --}}
    <x-card title="Dashboard Widgets & Announcements (x_dashboard_widgets)">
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
