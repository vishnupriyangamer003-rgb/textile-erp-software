{{--
    Phase 29.3 / 29.4 — Studio tab 9: "Theme & Dashboard Layout".

    LEFT  — Company Theme & Sign-in (x_ui_themes): theme preset, density,
            light/dark default, sidebar default, branded sign-in copy and
            images, locale + date/number formats, with an Alpine LIVE
            SAMPLE (client-side only — nothing here mutates data until the
            audited form is submitted).

    RIGHT — Dashboard Layout Builder (x_dashboard_widgets): reorder, hide/
            show, resize (column span) and move tiles between the KPI row
            and the widget grid in one audited write.

    All strings are escaped on output; images are server-generated
    branding/{companyId}/… paths only (§6.6).
--}}
<div class="grid gap-6 lg:grid-cols-2"
     x-data="studioThemePreview({
         presets: @json($uiThemePresets),
         styles: @json($uiDesignStyles ?? []),
         assetBase: @js(asset('')),
         preset: @js(old('theme_preset', $uiTheme?->theme_preset ?? 'default')),
         designStyle: @js(old('design_style', $uiTheme?->design_style ?? 'default')),
         density: @js(old('density', $uiTheme?->density ?? 'comfortable')),
         headline: @js(old('login_headline', $uiTheme?->login_headline ?? '')),
         subtext: @js(old('login_subtext', $uiTheme?->login_subtext ?? ''))
     })"
     @keydown.escape.window="closePreview()">

    {{-- ===================== THEME FORM ===================== --}}
    <x-card title="Company Theme & Sign-in (x_ui_themes)">
        <form method="POST" action="{{ route('superadmin.studio.theme.update', $company) }}"
              enctype="multipart/form-data" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="border-t border-surface-line pt-4">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Full UI Design Style (Phase 32)</span>
                    <span class="text-[11px] text-surface-soft">Applies across login, sidebar, cards, tables &amp; buttons</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (($uiDesignStyles ?? []) as $styleKey => $styleMeta)
                        <label class="group relative flex cursor-pointer flex-col overflow-hidden rounded-xl border transition"
                               :class="designStyle === '{{ $styleKey }}'
                                   ? 'border-brand-600 bg-brand-500/5 ring-2 ring-brand-500/30'
                                   : 'border-surface-line bg-surface-card hover:border-brand-400/60'">
                            <input type="radio" name="design_style" value="{{ $styleKey }}"
                                   class="sr-only" x-model="designStyle" data-live
                                   @checked(old('design_style', $uiTheme?->design_style ?? 'default') === $styleKey)>
                            @if (! empty($styleMeta['preview_image']))
                                <div class="relative aspect-[16/10] w-full overflow-hidden border-b border-surface-line bg-surface-muted">
                                    <img src="{{ asset($styleMeta['preview_image']) }}"
                                         alt="{{ $styleMeta['label'] ?? $styleKey }} preview"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105">
                                    <button type="button"
                                            @click.prevent.stop="openPreview('{{ $styleKey }}')"
                                            class="absolute right-2 top-2 inline-flex items-center gap-1 rounded-md bg-slate-900/75 px-2 py-1 text-[10px] font-semibold text-white backdrop-blur-sm transition hover:bg-slate-900"
                                            title="Zoom {{ $styleMeta['label'] ?? $styleKey }} preview">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M11 8v6"/><path d="M8 11h6"/></svg>
                                        Zoom
                                    </button>
                                </div>
                            @endif
                            <div class="p-3">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-surface-ink">{{ $styleMeta['label'] ?? $styleKey }}</span>
                                    <span class="rounded-full bg-surface-muted px-2 py-0.5 text-[10px] font-semibold text-surface-soft">
                                        {{ $styleMeta['badge'] ?? '' }}
                                    </span>
                                </div>
                                <p class="text-[11px] leading-snug text-surface-soft">{{ $styleMeta['description'] ?? '' }}</p>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="theme_preset">Theme Preset</label>
                    <select id="theme_preset" name="theme_preset" class="field"
                            x-model="preset" data-live>
                        @foreach (array_keys($uiThemePresets) as $presetKey)
                            <option value="{{ $presetKey }}"
                                @selected(old('theme_preset', $uiTheme?->theme_preset ?? 'default') === $presetKey)>
                                {{ $uiThemePresets[$presetKey]['label'] ?? $presetKey }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="density">Table Density</label>
                    <select id="density" name="density" class="field" x-model="density" data-live>
                        @foreach (\App\Models\SuperAdmin\XUiTheme::DENSITIES as $densityOption)
                            <option value="{{ $densityOption }}"
                                @selected(old('density', $uiTheme?->density ?? 'comfortable') === $densityOption)>
                                {{ ucfirst($densityOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="border-t border-surface-line pt-4">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Full UI Design Style (Phase 32)</span>
                    <span class="text-[11px] text-surface-soft">Applies across login, sidebar, cards, tables &amp; buttons</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (($uiDesignStyles ?? []) as $styleKey => $styleMeta)
                        <label class="group relative flex cursor-pointer flex-col overflow-hidden rounded-xl border transition"
                               :class="designStyle === '{{ $styleKey }}'
                                   ? 'border-brand-600 bg-brand-500/5 ring-2 ring-brand-500/30'
                                   : 'border-surface-line bg-surface-card hover:border-brand-400/60'">
                            <input type="radio" name="design_style" value="{{ $styleKey }}"
                                   class="sr-only" x-model="designStyle" data-live
                                   @checked(old('design_style', $uiTheme?->design_style ?? 'default') === $styleKey)>
                            @if (! empty($styleMeta['preview_image']))
                                <div class="relative aspect-[16/10] w-full overflow-hidden border-b border-surface-line bg-surface-muted">
                                    <img src="{{ asset($styleMeta['preview_image']) }}"
                                         alt="{{ $styleMeta['label'] ?? $styleKey }} preview"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105">
                                    <button type="button"
                                            @click.prevent.stop="openPreview('{{ $styleKey }}')"
                                            class="absolute right-2 top-2 inline-flex items-center gap-1 rounded-md bg-slate-900/75 px-2 py-1 text-[10px] font-semibold text-white backdrop-blur-sm transition hover:bg-slate-900"
                                            title="Zoom {{ $styleMeta['label'] ?? $styleKey }} preview">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M11 8v6"/><path d="M8 11h6"/></svg>
                                        Zoom
                                    </button>
                                </div>
                            @endif
                            <div class="p-3">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-surface-ink">{{ $styleMeta['label'] ?? $styleKey }}</span>
                                    <span class="rounded-full bg-surface-muted px-2 py-0.5 text-[10px] font-semibold text-surface-soft">
                                        {{ $styleMeta['badge'] ?? '' }}
                                    </span>
                                </div>
                                <p class="text-[11px] leading-snug text-surface-soft">{{ $styleMeta['description'] ?? '' }}</p>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="default_theme">Default Light / Dark</label>
                    <select id="default_theme" name="default_theme" class="field">
                        @foreach (\App\Models\SuperAdmin\XUiTheme::DEFAULT_THEMES as $themeOption)
                            <option value="{{ $themeOption }}"
                                @selected(old('default_theme', $uiTheme?->default_theme ?? 'system') === $themeOption)>
                                {{ ucfirst($themeOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-surface-ink">
                        <input type="checkbox" name="sidebar_collapsed_default" value="1" class="rounded border-surface-line"
                               @checked(old('sidebar_collapsed_default', $uiTheme?->sidebar_collapsed_default ?? false))>
                        Start with the sidebar collapsed
                    </label>
                </div>
            </div>

            <div class="border-t border-surface-line pt-4">
                <div class="mb-3 text-xs font-semibold uppercase tracking-wider text-surface-muted">
                    Branded sign-in page
                </div>

                <div class="grid gap-4">
                    <div>
                        <label class="label" for="login_headline">Headline</label>
                        <input id="login_headline" name="login_headline" type="text" class="field" maxlength="120"
                               x-model="headline" data-live
                               value="{{ old('login_headline', $uiTheme?->login_headline ?? '') }}"
                               placeholder="e.g. Welcome to Sri Lakshmi Mills">
                    </div>
                    <div>
                        <label class="label" for="login_subtext">Subtext</label>
                        <input id="login_subtext" name="login_subtext" type="text" class="field" maxlength="240"
                               x-model="subtext" data-live
                               value="{{ old('login_subtext', $uiTheme?->login_subtext ?? '') }}"
                               placeholder="e.g. Enter your credentials to open the mill workspace.">
                    </div>

                    <div class="border-t border-surface-line pt-4">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Full UI Design Style (Phase 32)</span>
                    <span class="text-[11px] text-surface-soft">Applies across login, sidebar, cards, tables &amp; buttons</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (($uiDesignStyles ?? []) as $styleKey => $styleMeta)
                        <label class="group relative flex cursor-pointer flex-col overflow-hidden rounded-xl border transition"
                               :class="designStyle === '{{ $styleKey }}'
                                   ? 'border-brand-600 bg-brand-500/5 ring-2 ring-brand-500/30'
                                   : 'border-surface-line bg-surface-card hover:border-brand-400/60'">
                            <input type="radio" name="design_style" value="{{ $styleKey }}"
                                   class="sr-only" x-model="designStyle" data-live
                                   @checked(old('design_style', $uiTheme?->design_style ?? 'default') === $styleKey)>
                            @if (! empty($styleMeta['preview_image']))
                                <div class="relative aspect-[16/10] w-full overflow-hidden border-b border-surface-line bg-surface-muted">
                                    <img src="{{ asset($styleMeta['preview_image']) }}"
                                         alt="{{ $styleMeta['label'] ?? $styleKey }} preview"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105">
                                    <button type="button"
                                            @click.prevent.stop="openPreview('{{ $styleKey }}')"
                                            class="absolute right-2 top-2 inline-flex items-center gap-1 rounded-md bg-slate-900/75 px-2 py-1 text-[10px] font-semibold text-white backdrop-blur-sm transition hover:bg-slate-900"
                                            title="Zoom {{ $styleMeta['label'] ?? $styleKey }} preview">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M11 8v6"/><path d="M8 11h6"/></svg>
                                        Zoom
                                    </button>
                                </div>
                            @endif
                            <div class="p-3">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-surface-ink">{{ $styleMeta['label'] ?? $styleKey }}</span>
                                    <span class="rounded-full bg-surface-muted px-2 py-0.5 text-[10px] font-semibold text-surface-soft">
                                        {{ $styleMeta['badge'] ?? '' }}
                                    </span>
                                </div>
                                <p class="text-[11px] leading-snug text-surface-soft">{{ $styleMeta['description'] ?? '' }}</p>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="login_logo">Logo (JPG/PNG/WebP, ≤ 2 MB)</label>
                            <input id="login_logo" name="login_logo" type="file" accept="image/jpeg,image/png,image/webp" class="field">
                            @if ($uiTheme?->login_logo_path)
                                <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-surface-soft">
                                    <input type="checkbox" name="clear_logo" value="1" class="rounded border-surface-line">
                                    Remove the stored logo
                                </label>
                            @endif
                        </div>
                        <div>
                            <label class="label" for="login_background">Background (JPG/PNG/WebP, ≤ 2 MB)</label>
                            <input id="login_background" name="login_background" type="file" accept="image/jpeg,image/png,image/webp" class="field">
                            @if ($uiTheme?->login_background_path)
                                <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-surface-soft">
                                    <input type="checkbox" name="clear_background" value="1" class="rounded border-surface-line">
                                    Remove the stored background
                                </label>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-4 border-t border-surface-line pt-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="locale">Page Language</label>
                    <select id="locale" name="locale" class="field">
                        @foreach (\App\Models\SuperAdmin\XUiTheme::LOCALES as $localeOption)
                            <option value="{{ $localeOption }}"
                                @selected(old('locale', $uiTheme?->locale ?? 'en') === $localeOption)>
                                {{ strtoupper($localeOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="date_format">Date Format</label>
                    <select id="date_format" name="date_format" class="field">
                        @foreach (\App\Models\SuperAdmin\XUiTheme::DATE_FORMATS as $formatOption)
                            <option value="{{ $formatOption }}"
                                @selected(old('date_format', $uiTheme?->date_format ?? 'd M Y') === $formatOption)>
                                {{ $formatOption }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="number_format">Number Format</label>
                    <select id="number_format" name="number_format" class="field">
                        @foreach (\App\Models\SuperAdmin\XUiTheme::NUMBER_FORMATS as $formatOption)
                            <option value="{{ $formatOption }}"
                                @selected(old('number_format', $uiTheme?->number_format ?? '1,234.56') === $formatOption)>
                                {{ $formatOption }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Client-side live sample — mirrors both the :root color tokens
                 and the selected Phase 32 Design Style (`data-design-style`). --}}
            <div class="rounded-xl border border-surface-line bg-surface-muted/60 p-4"
                 :data-design-style="designStyle">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Live sample (<span x-text="designStyle"></span>)</span>
                    <span class="text-[10px] font-medium text-surface-soft">preview only — saves on submit</span>
                </div>
                <div class="erp-card p-3.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="btn-primary inline-flex h-7 items-center px-3 text-[11px] font-semibold text-white"
                              :style="`background-color: ${presetInfo.primary}`">Save</span>
                        <span class="btn-secondary inline-flex h-7 items-center border px-3 text-[11px] font-semibold"
                              :style="{ borderColor: presetInfo.primary, color: presetInfo.primary }">Cancel</span>
                        <span class="badge ml-auto text-[10px]" :style="{ color: presetInfo.accent }">{{ $company->code }} · sample</span>
                    </div>
                    <input type="text" readonly value="Sample search / input"
                           class="field mt-2.5 h-8 text-[11px]" />
                    <table class="erp-table mt-2 w-full text-[11px]">
                        <thead>
                            <tr class="text-left text-surface-muted">
                                <th class="py-1 font-semibold">Roll</th>
                                <th class="py-1 font-semibold">Meters</th>
                            </tr>
                        </thead>
                        <tbody :style="`padding-block: ${density === 'compact' ? '2px' : '7px'}`">
                            <tr class="border-t border-surface-line">
                                <td class="py-1">R-1042</td>
                                <td class="py-1">1,240.50</td>
                            </tr>
                            <tr class="border-t border-surface-line">
                                <td class="py-1">R-1043</td>
                                <td class="py-1">980.00</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="mt-2 border-t border-surface-line pt-2">
                        <div class="text-[13px] font-bold" x-text="headline || 'Welcome back'"></div>
                        <div class="text-[11px] text-surface-soft" x-text="subtext || 'Enter your username or email to access your workspace.'"></div>
                    </div>
                </div>
            </div>

            <div>
                <label class="label" for="theme_reason">Reason for change</label>
                <input id="theme_reason" name="reason" type="text" class="field" required
                       placeholder="e.g. Apply brand theme and dense tables for Sri Lakshmi Mills">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save theme</button>
            </div>
        </form>
    </x-card>

    {{-- ===================== DASHBOARD LAYOUT ===================== --}}
    <x-card title="Dashboard Layout Builder (x_dashboard_widgets)">
        @if ($widgets->isEmpty())
            <p class="text-sm text-surface-soft">
                No dashboard widgets yet. Add them on the
                <a href="{{ route('superadmin.studio.show', ['company' => $company, 'tab' => 'branding']) }}"
                   class="font-semibold text-brand-600 hover:underline">Branding &amp; Studio</a>
                tab, then arrange them here.
            </p>
        @else
            <form method="POST" action="{{ route('superadmin.studio.widgets.layout.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <p class="text-xs text-surface-soft">
                    Drag-free ordering: set the number yourself (lower runs first). Hidden tiles keep their
                    place and reappear when shown. KPI tiles sit in the four-card row at the top of the
                    dashboard; widget tiles fill the grid below.
                </p>

                <div class="space-y-3">
                    @foreach ($widgets as $index => $widget)
                        <div class="rounded-xl border border-surface-line bg-surface-soft/50 p-3">
                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-surface-ink">{{ $widget->title }}</span>
                                <span class="flex items-center gap-1.5 text-[10px] font-medium">
                                    @unless ($widget->is_active)
                                        <span class="rounded-full bg-surface-muted px-2 py-0.5 text-surface-soft">inactive</span>
                                    @endunless
                                    @unless ($widget->is_visible)
                                        <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300">hidden</span>
                                    @endunless
                                    <span class="rounded-full bg-brand-500/10 px-2 py-0.5 text-brand-700 dark:text-brand-300">{{ $widget->area }}</span>
                                </span>
                            </div>

                            <input type="hidden" name="layout[{{ $index }}][id]" value="{{ $widget->id }}">

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label class="label" for="layout_sort_{{ $widget->id }}">Order</label>
                                    <input id="layout_sort_{{ $widget->id }}" type="number" min="0" max="9999" class="field"
                                           name="layout[{{ $index }}][sort_order]"
                                           value="{{ old("layout.{$index}.sort_order", $widget->sort_order) }}">
                                </div>
                                <div>
                                    <label class="label" for="layout_span_{{ $widget->id }}">Width</label>
                                    <select id="layout_span_{{ $widget->id }}" class="field" name="layout[{{ $index }}][column_span]">
                                        @for ($span = 1; $span <= 3; $span++)
                                            <option value="{{ $span }}"
                                                @selected((int) old("layout.{$index}.column_span", $widget->column_span) === $span)>
                                                {{ $span === 1 ? '1 column' : "{$span} columns" }}
                                            </option>
                                        @endfor
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="layout_area_{{ $widget->id }}">Area</label>
                                    <select id="layout_area_{{ $widget->id }}" class="field" name="layout[{{ $index }}][area]">
                                        @foreach ($widgetAreas as $areaOption)
                                            <option value="{{ $areaOption }}"
                                                @selected(old("layout.{$index}.area", $widget->area) === $areaOption)>
                                                {{ $areaOption === 'kpi' ? 'KPI row' : 'Widget grid' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <label class="mt-2 inline-flex cursor-pointer items-center gap-2 text-xs text-surface-ink">
                                <input type="checkbox" class="rounded border-surface-line"
                                       name="layout[{{ $index }}][is_visible]" value="1"
                                       @checked(old("layout.{$index}.is_visible", $widget->is_visible))>
                                Show on the dashboard
                            </label>
                        </div>
                    @endforeach
                </div>

                <div>
                    <label class="label" for="layout_reason">Reason for change</label>
                    <input id="layout_reason" name="reason" type="text" class="field" required
                           placeholder="e.g. Put dispatch KPIs first and hide the trial tile">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Save dashboard layout</button>
                </div>
            </form>
        @endif
    </x-card>

    {{-- ===================== THEME PREVIEW LIGHTBOX ===================== --}}
    <div id="theme-preview-lightbox"
         x-show="previewModalStyle !== null"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm"
         role="dialog"
         aria-modal="true"
         @click="closePreview()">
        <div class="w-full max-w-4xl overflow-hidden rounded-2xl border border-surface-line bg-surface-card shadow-2xl"
             @click.stop>
            <div class="flex items-center justify-between gap-4 border-b border-surface-line px-5 py-3.5">
                <div class="flex items-center gap-2.5">
                    <h3 class="text-sm font-bold text-surface-ink" x-text="previewMeta?.label || 'Theme Preview'"></h3>
                    <span class="rounded-full bg-surface-muted px-2.5 py-0.5 text-[11px] font-semibold text-surface-soft"
                          x-text="previewMeta?.badge || ''"></span>
                </div>
                <button type="button"
                        @click="closePreview()"
                        class="rounded-lg p-1.5 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        aria-label="Close preview">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <div class="bg-surface-muted p-4">
                <template x-if="previewMeta?.preview_image">
                    <img :src="assetBase + previewMeta.preview_image"
                         :alt="(previewMeta?.label || '') + ' preview'"
                         class="w-full rounded-xl border border-surface-line shadow-sm">
                </template>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-surface-line px-5 py-3.5">
                <p class="text-xs text-surface-soft" x-text="previewMeta?.description || ''"></p>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn-secondary" @click="closePreview()">Close</button>
                    <button type="button" class="btn-primary" @click="selectFromPreview()">Use this style</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    /**
     * Phase 29/32 — client-side live sample & preview lightbox for the theme form.
     * Pure preview: mirrors what the server-side :root block + data-design-style
     * will emit, and never touches localStorage or any saved data.
     */
    function studioThemePreview(config) {
        return {
            preset: config.preset,
            designStyle: config.designStyle || 'default',
            density: config.density,
            headline: config.headline,
            subtext: config.subtext,
            previewModalStyle: null,
            styles: config.styles || {},
            assetBase: config.assetBase || '/',

            get presetInfo() {
                return this.presets[this.preset] || this.presets['default']
                    || { primary: '#4f46e5', accent: '#0d9488' };
            },

            get previewMeta() {
                return this.previewModalStyle ? (this.styles[this.previewModalStyle] || null) : null;
            },

            openPreview(key) {
                this.previewModalStyle = key;
            },

            closePreview() {
                this.previewModalStyle = null;
            },

            selectFromPreview() {
                if (this.previewModalStyle) {
                    this.designStyle = this.previewModalStyle;
                }
                this.closePreview();
            },

            presets: config.presets,
        };
    }
</script>
