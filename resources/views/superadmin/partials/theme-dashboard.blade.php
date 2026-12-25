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
{{--
    Phase 29.3 / 29.4 / 32 — Studio tab 9: "Theme & Dashboard Layout".

    LEFT  — Single Theme Style Gallery (5 Design Styles with 16:10 preview images).
            Clicking any theme card opens `#theme-customize-modal` with the full
            preview image, live interactive sample, and all customization inputs
            (Color Preset, Density, Default Light/Dark, Sidebar, Sign-in Branding,
            Locale/Date/Number, Reason & Save).

    RIGHT — Dashboard Layout Builder (x_dashboard_widgets): reorder, hide/show,
            resize (column span) and move tiles between KPI row and widget grid.
--}}
@php
    $savedStyle = $uiTheme?->design_style ?? 'default';
    $savedStyleMeta = $uiDesignStyles[$savedStyle] ?? ['label' => ucfirst($savedStyle), 'badge' => ''];
@endphp

<div class="grid gap-6 lg:grid-cols-2"
     x-data="studioThemePreview({
         presets: @js($uiThemePresets),
         styles: @js($uiDesignStyles ?? []),
         assetBase: @js(asset('')),
         preset: @js(old('theme_preset', $uiTheme?->theme_preset ?? 'default')),
         designStyle: @js(old('design_style', $savedStyle)),
         colorMode: @js(old('color_mode', $uiTheme?->color_mode ?? 'preset')),
         customPrimary: @js(old('custom_primary_color', $uiTheme?->custom_primary_color ?? '#4f46e5')),
         customAccent: @js(old('custom_accent_color', $uiTheme?->custom_accent_color ?? '#0d9488')),
         gradientFrom: @js(old('gradient_from', $uiTheme?->gradient_from ?? '#4f46e5')),
         gradientTo: @js(old('gradient_to', $uiTheme?->gradient_to ?? '#06b6d4')),
         gradientAngle: @js(old('gradient_angle', $uiTheme?->gradient_angle ?? '135deg')),
         density: @js(old('density', $uiTheme?->density ?? 'comfortable')),
         headline: @js(old('login_headline', $uiTheme?->login_headline ?? '')),
         subtext: @js(old('login_subtext', $uiTheme?->login_subtext ?? '')),
         openOnBoot: @js($errors->hasAny(['theme_preset', 'design_style', 'color_mode', 'custom_primary_color', 'custom_accent_color', 'gradient_from', 'gradient_to', 'gradient_angle', 'density', 'default_theme', 'login_headline', 'login_subtext', 'login_logo', 'login_background', 'locale', 'date_format', 'number_format', 'reason']))
     })"
     @keydown.escape.window="closeCustomizer()">

    {{-- ===================== THEME GALLERY (ONE CLEAN LIST) ===================== --}}
    <x-card title="Company Theme & Sign-in (x_ui_themes)">
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-surface-line bg-surface-muted/50 px-4 py-3">
                <div class="text-xs text-surface-soft">
                    <span class="font-semibold text-surface-ink">Active theme:</span>
                    {{ $savedStyleMeta['label'] ?? $savedStyle }}
                    · {{ $uiThemePresets[$uiTheme?->theme_preset ?? 'default']['label'] ?? 'Default Indigo' }}
                    · {{ ucfirst($uiTheme?->default_theme ?? 'system') }}
                    · {{ ucfirst($uiTheme?->density ?? 'comfortable') }}
                </div>
                <button type="button"
                        class="btn-secondary !py-1.5 text-xs"
                        @click="openCustomizer(designStyle)">
                    Customize active theme
                </button>
            </div>

            <div>
                <div class="mb-2.5 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Select a Theme Design Style</span>
                    <span class="text-[11px] text-surface-soft">Click any theme card to preview &amp; customize</span>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (($uiDesignStyles ?? []) as $styleKey => $styleMeta)
                        @php($isSaved = $savedStyle === $styleKey)
                        <button type="button"
                                @click="openCustomizer('{{ $styleKey }}')"
                                class="group relative flex flex-col overflow-hidden rounded-xl border text-left transition"
                                :class="designStyle === '{{ $styleKey }}'
                                    ? 'border-brand-600 bg-brand-500/5 ring-2 ring-brand-500/30'
                                    : 'border-surface-line bg-surface-card hover:border-brand-400/60'">
                            @if (! empty($styleMeta['preview_image']))
                                <div class="relative aspect-[16/10] w-full overflow-hidden border-b border-surface-line bg-surface-muted">
                                    <img src="{{ asset($styleMeta['preview_image']) }}"
                                         alt="{{ $styleMeta['label'] ?? $styleKey }} preview"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105">
                                    @if ($isSaved)
                                        <span class="absolute left-2 top-2 rounded-full bg-brand-600 px-2 py-0.5 text-[10px] font-bold text-white shadow-sm">
                                            Active
                                        </span>
                                    @endif
                                    <span class="absolute right-2 top-2 rounded-md bg-slate-900/75 px-2 py-0.5 text-[10px] font-semibold text-white backdrop-blur-sm opacity-0 transition group-hover:opacity-100">
                                        Customize
                                    </span>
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
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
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
                                        <span class="rounded bg-amber-500/15 px-1.5 py-0.5 text-amber-700 dark:text-amber-300">disabled</span>
                                    @endunless
                                    <span class="rounded bg-surface-line/70 px-1.5 py-0.5 text-surface-soft">{{ $widget->key }}</span>
                                </span>
                            </div>

                            <input type="hidden" name="layout[{{ $index }}][id]" value="{{ $widget->id }}">

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label class="label" for="layout_area_{{ $widget->id }}">Area</label>
                                    <select id="layout_area_{{ $widget->id }}"
                                            name="layout[{{ $index }}][area]" class="field">
                                        @foreach ($widgetAreas as $areaOption)
                                            <option value="{{ $areaOption }}"
                                                @selected(old("layout.{$index}.area", $widget->area ?? 'widget') === $areaOption)>
                                                {{ $areaOption === 'kpi' ? 'KPI row' : 'Widget grid' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="layout_order_{{ $widget->id }}">Order</label>
                                    <input id="layout_order_{{ $widget->id }}"
                                           name="layout[{{ $index }}][sort_order]" type="number"
                                           min="0" max="9999" class="field"
                                           value="{{ old("layout.{$index}.sort_order", $widget->sort_order ?? 0) }}">
                                </div>
                                <div>
                                    <label class="label" for="layout_span_{{ $widget->id }}">Width</label>
                                    <select id="layout_span_{{ $widget->id }}"
                                            name="layout[{{ $index }}][column_span]" class="field">
                                        @foreach ([1 => '1 column', 2 => '2 columns', 3 => 'Full row (3)'] as $span => $spanLabel)
                                            <option value="{{ $span }}"
                                                @selected((int) old("layout.{$index}.column_span", $widget->column_span ?? 1) === $span)>
                                                {{ $spanLabel }}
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

    {{-- ===================== THEME CUSTOMIZE MODAL ===================== --}}
    <div id="theme-customize-modal"
         x-show="modalOpen"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/75 p-4 backdrop-blur-sm"
         role="dialog"
         aria-modal="true"
         aria-labelledby="theme-customize-title"
         @click="closeCustomizer()">
        <div id="theme-customize-modal-dialog"
             class="my-auto flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-surface-line bg-surface-card shadow-2xl"
             @click.stop>

            <div class="flex shrink-0 items-center justify-between gap-4 border-b border-surface-line px-6 py-4">
                <div class="flex items-center gap-2.5">
                    <h3 id="theme-customize-title" class="text-base font-bold text-surface-ink"
                        x-text="'Customize · ' + (activeMeta?.label || 'Theme')"></h3>
                    <span class="rounded-full bg-surface-muted px-2.5 py-0.5 text-[11px] font-semibold text-surface-soft"
                          x-text="activeMeta?.badge || ''"></span>
                </div>
                <button type="button"
                        @click="closeCustomizer()"
                        class="rounded-lg p-1.5 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        aria-label="Close modal">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('superadmin.studio.theme.update', $company) }}"
                  enctype="multipart/form-data"
                  class="grid flex-1 gap-6 overflow-y-auto p-6 lg:grid-cols-12">
                @csrf
                @method('PUT')
                <input type="hidden" name="design_style" :value="designStyle">

                {{-- Left column inside modal: Preview Image + Live Interactive Sample --}}
                <div class="space-y-4 lg:col-span-5">
                    <div class="overflow-hidden rounded-xl border border-surface-line bg-surface-muted">
                        <template x-if="activeMeta?.preview_image">
                            <img :src="assetBase + activeMeta.preview_image"
                                 :alt="(activeMeta?.label || '') + ' preview'"
                                 class="aspect-[16/10] w-full object-cover object-top">
                        </template>
                        <div class="border-t border-surface-line bg-surface-card px-3.5 py-2.5">
                            <p class="text-xs text-surface-soft" x-text="activeMeta?.description || ''"></p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-surface-line bg-surface-muted/60 p-4"
                         :data-design-style="designStyle">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">
                                Live sample (<span x-text="designStyle"></span>)
                            </span>
                            <span class="text-[10px] font-medium text-surface-soft">preview only</span>
                        </div>
                        <div class="erp-card p-3.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="btn-primary inline-flex h-7 items-center px-3 text-[11px] font-semibold text-white"
                                      :style="`background: ${effectiveBg}`">Save</span>
                                <span class="btn-secondary inline-flex h-7 items-center border px-3 text-[11px] font-semibold"
                                      :style="{ borderColor: effectivePrimary, color: effectivePrimary }">Cancel</span>
                                <span class="badge ml-auto text-[10px]" :style="{ color: effectiveAccent }">{{ $company->code }} · sample</span>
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
                </div>

                {{-- Right column inside modal: All Customization Inputs --}}
                <div class="space-y-4 lg:col-span-7">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="theme_preset">Color Preset</label>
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

                    <div class="rounded-xl border border-surface-line bg-surface-muted/40 p-3.5 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-surface-muted">Root Color Mode</span>
                            <div class="inline-flex rounded-lg border border-surface-line bg-surface-card p-0.5 text-xs">
                                @foreach (['preset' => 'Preset', 'single' => 'Single Color', 'gradient' => 'Gradient'] as $modeKey => $modeLabel)
                                    <label class="cursor-pointer rounded-md px-2.5 py-1 font-semibold transition"
                                           :class="colorMode === '{{ $modeKey }}' ? 'bg-brand-600 text-white' : 'text-surface-soft hover:text-surface-ink'">
                                        <input type="radio" name="color_mode" value="{{ $modeKey }}"
                                               class="sr-only" x-model="colorMode"
                                               @checked(old('color_mode', $uiTheme?->color_mode ?? 'preset') === $modeKey)>
                                        {{ $modeLabel }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div x-show="colorMode === 'single'" x-cloak class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="custom_primary_color">Primary Root Color</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="customPrimary"
                                           class="h-9 w-11 shrink-0 cursor-pointer rounded border border-surface-line bg-surface-card p-0.5">
                                    <input id="custom_primary_color" name="custom_primary_color" type="text"
                                           x-model="customPrimary" maxlength="7" placeholder="#4f46e5" class="field font-mono text-xs">
                                </div>
                            </div>
                            <div>
                                <label class="label" for="custom_accent_color">Accent Root Color</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="customAccent"
                                           class="h-9 w-11 shrink-0 cursor-pointer rounded border border-surface-line bg-surface-card p-0.5">
                                    <input id="custom_accent_color" name="custom_accent_color" type="text"
                                           x-model="customAccent" maxlength="7" placeholder="#0d9488" class="field font-mono text-xs">
                                </div>
                            </div>
                        </div>

                        <div x-show="colorMode === 'gradient'" x-cloak class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="label" for="gradient_from">Gradient From</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="gradientFrom"
                                           class="h-9 w-10 shrink-0 cursor-pointer rounded border border-surface-line bg-surface-card p-0.5">
                                    <input id="gradient_from" name="gradient_from" type="text"
                                           x-model="gradientFrom" maxlength="7" placeholder="#4f46e5" class="field font-mono text-xs">
                                </div>
                            </div>
                            <div>
                                <label class="label" for="gradient_to">Gradient To</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="gradientTo"
                                           class="h-9 w-10 shrink-0 cursor-pointer rounded border border-surface-line bg-surface-card p-0.5">
                                    <input id="gradient_to" name="gradient_to" type="text"
                                           x-model="gradientTo" maxlength="7" placeholder="#06b6d4" class="field font-mono text-xs">
                                </div>
                            </div>
                            <div>
                                <label class="label" for="gradient_angle">Angle</label>
                                <select id="gradient_angle" name="gradient_angle" x-model="gradientAngle" class="field">
                                    @foreach (\App\Models\SuperAdmin\XUiTheme::GRADIENT_ANGLES as $angleOption)
                                        <option value="{{ $angleOption }}"
                                            @selected(old('gradient_angle', $uiTheme?->gradient_angle ?? '135deg') === $angleOption)>
                                            {{ $angleOption }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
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
                        <div class="grid gap-3">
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
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="login_logo">Logo (JPG/PNG/WebP, ≤ 2 MB)</label>
                                    <input id="login_logo" name="login_logo" type="file" accept="image/jpeg,image/png,image/webp" class="field">
                                    @if ($uiTheme?->login_logo_path)
                                        <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-surface-soft">
                                            <input type="checkbox" name="clear_logo" value="1" class="rounded border-surface-line">
                                            Remove stored logo
                                        </label>
                                    @endif
                                </div>
                                <div>
                                    <label class="label" for="login_background">Background (JPG/PNG/WebP, ≤ 2 MB)</label>
                                    <input id="login_background" name="login_background" type="file" accept="image/jpeg,image/png,image/webp" class="field">
                                    @if ($uiTheme?->login_background_path)
                                        <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-surface-soft">
                                            <input type="checkbox" name="clear_background" value="1" class="rounded border-surface-line">
                                            Remove stored background
                                        </label>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-3 border-t border-surface-line pt-4 sm:grid-cols-3">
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

                    <div class="border-t border-surface-line pt-4">
                        <label class="label" for="theme_reason">Reason for change</label>
                        <input id="theme_reason" name="reason" type="text" class="field" required
                               placeholder="e.g. Apply Claymorphism and brand colors for Sri Lakshmi Mills">
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" class="btn-secondary" @click="closeCustomizer()">Cancel</button>
                        <button type="submit" class="btn-primary">Save theme</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    /**
     * Phase 29/32 — single theme gallery + modal customizer.
     * Pure client-side preview until the audited form is submitted.
     */
    function studioThemePreview(config) {
        return {
            preset: config.preset,
            designStyle: config.designStyle || 'default',
            colorMode: config.colorMode || 'preset',
            customPrimary: config.customPrimary || '#4f46e5',
            customAccent: config.customAccent || '#0d9488',
            gradientFrom: config.gradientFrom || '#4f46e5',
            gradientTo: config.gradientTo || '#06b6d4',
            gradientAngle: config.gradientAngle || '135deg',
            density: config.density,
            headline: config.headline,
            subtext: config.subtext,
            modalOpen: Boolean(config.openOnBoot),
            styles: config.styles || {},
            assetBase: config.assetBase || '/',

            get presetInfo() {
                return this.presets[this.preset] || this.presets['default']
                    || { primary: '#4f46e5', accent: '#0d9488' };
            },

            get effectivePrimary() {
                if (this.colorMode === 'single') return this.customPrimary || this.presetInfo.primary;
                if (this.colorMode === 'gradient') return this.gradientFrom || this.presetInfo.primary;
                return this.presetInfo.primary;
            },

            get effectiveAccent() {
                if (this.colorMode === 'single') return this.customAccent || this.presetInfo.accent;
                if (this.colorMode === 'gradient') return this.gradientTo || this.presetInfo.accent;
                return this.presetInfo.accent;
            },

            get effectiveBg() {
                if (this.colorMode === 'gradient') {
                    return `linear-gradient(${this.gradientAngle || '135deg'}, ${this.effectivePrimary}, ${this.effectiveAccent})`;
                }
                return this.effectivePrimary;
            },

            get activeMeta() {
                return this.styles[this.designStyle] || this.styles['default'] || null;
            },

            openCustomizer(styleKey) {
                if (styleKey) {
                    this.designStyle = styleKey;
                }
                this.modalOpen = true;
            },

            closeCustomizer() {
                this.modalOpen = false;
            },

            presets: config.presets,
        };
    }
</script>
