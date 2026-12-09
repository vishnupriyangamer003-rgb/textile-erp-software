<x-app-layout :title="'Print Templates · ' . $company->name">
    <x-page-header
        :title="'Printable Document Studio · ' . $company->name"
        :subtitle="'Pick one of the 4 presets, flip the paper / QR / signature / batch toggles, and watch the real printout update live on the right. Quantity-only documents — never prices.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.studio.show', $company) }}" class="btn-secondary">Software Studio</a>
                <a href="{{ route('superadmin.show', $company) }}" class="btn-secondary">Control plane</a>
            </div>
        </x-slot>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,420px)_minmax(0,1fr)]">
        {{-- ============ LEFT: controls ============ --}}
        <div class="space-y-6">
            <x-card title="Document & Preset">
                <form id="tpl-form" method="POST" action="{{ route('superadmin.templates.update', $company) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="label" for="doc_type">Document</label>
                        <select id="doc_type" name="doc_type" class="field">
                            @foreach ($docTypes as $key => $label)
                                <option value="{{ $key }}" {{ old('doc_type', request('doc_type', 'grn_receipt')) === $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <fieldset>
                        <legend class="label">Design preset</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($presets as $key => $label)
                                <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-gray-200 p-3 hover:border-indigo-400 dark:border-gray-700">
                                    <input type="radio" name="template_preset" value="{{ $key }}"
                                           data-live
                                           {{ old('template_preset', $templates->get(old('doc_type', request('doc_type', 'grn_receipt')))?->template_preset ?? 'classic_a4') === $key ? 'checked' : '' }}>
                                    <span class="text-sm">
                                        <span class="font-semibold">{{ $label }}</span>
                                        <span class="mt-0.5 block text-xs opacity-70">
                                            @switch($key)
                                                @case('classic_a4') Thick-border A4 challan with boxed title. @break
                                                @case('modern_minimal_saas') Rounded, airy, accent-pill SaaS look. @break
                                                @case('thermal_80mm') Dense monospace 80mm receipt roll. @break
                                                @case('detailed_traceability') Double-rule audit sheet with the full document chain. @break
                                            @endswitch
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="paper_size">Paper size</label>
                            <select id="paper_size" name="paper_size" class="field" data-live>
                                @foreach ($paperSizes as $size)
                                    <option value="{{ $size }}" {{ old('paper_size', $templates->get('grn_receipt')?->paper_size ?? 'A4') === $size ? 'selected' : '' }}>{{ $size }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="accent_color">Accent colour</label>
                            <input id="accent_color" name="accent_color" type="color" class="field h-10 p-1"
                                   value="{{ old('accent_color', $templates->get('grn_receipt')?->accent_color ?? '#4f46e5') }}" data-live>
                        </div>
                    </div>

                    <fieldset>
                        <legend class="label">Easy toggles</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ([
                                'show_qr_barcode' => 'QR / Barcode',
                                'show_signature_box' => 'Signature box',
                                'show_batch_lot' => 'Batch / lot (roll no.)',
                                'show_gst_header_fields' => 'GST header fields',
                            ] as $name => $label)
                                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700">
                                    <input type="checkbox" name="{{ $name }}" value="1" data-live
                                           {{ old($name, $templates->get('grn_receipt')?->{$name} ?? ($name === 'show_gst_header_fields' ? null : true)) ? 'checked' : '' }}>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div>
                        <label class="label" for="header_note">Header note (optional)</label>
                        <input id="header_note" name="header_note" type="text" class="field" maxlength="255"
                               value="{{ old('header_note', $templates->get('grn_receipt')?->header_note) }}"
                               placeholder="e.g. Goods must be checked before unloading">
                    </div>

                    <div>
                        <label class="label" for="footer_terms">Footer terms (optional)</label>
                        <textarea id="footer_terms" name="footer_terms" class="field" rows="2" maxlength="500"
                                  placeholder="e.g. Goods once accepted will not be taken back.">{{ old('footer_terms', $templates->get('grn_receipt')?->footer_terms) }}</textarea>
                    </div>

                    <div>
                        <label class="label" for="tpl_reason">Reason for change</label>
                        <input id="tpl_reason" name="reason" type="text" class="field" required
                               placeholder="e.g. Switch dispatch bills to the 80mm thermal roll">
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary">Save template</button>
                    </div>
                </form>
            </x-card>

            <x-card title="Audit trail (x_control_audits)">
                @forelse ($audits as $audit)
                    <div class="border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-800">
                        <span class="font-semibold">{{ ucfirst($audit->action) }}</span>
                        · {{ $audit->reason }}
                        <span class="opacity-60">— {{ $audit->created_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="text-sm opacity-70">No print-template changes yet.</p>
                @endforelse
            </x-card>
        </div>

        {{-- ============ RIGHT: live WYSIWYG preview ============ --}}
        <div class="xl:sticky xl:top-4 xl:self-start">
            <x-card title="Live preview — exactly what prints">
                <div class="mb-3 flex items-center justify-between gap-2 text-xs opacity-70">
                    <span>Updates as you toggle. Uses the newest real document of this type (sample sheet if none exist yet).</span>
                    <button type="button" id="tpl-refresh" class="btn-secondary">Refresh</button>
                </div>
                <iframe id="tpl-preview" title="Print preview"
                        class="h-[70vh] w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700"></iframe>
            </x-card>
        </div>
    </div>

    <script>
        (function () {
            const form = document.getElementById('tpl-form');
            const frame = document.getElementById('tpl-preview');
            const url = @json(route('superadmin.templates.preview', $company));
            let timer = null;

            function params() {
                const data = new FormData(form);
                const qs = new URLSearchParams();
                for (const [key, value] of data.entries()) {
                    if (value !== '' && value !== null) qs.set(key, value);
                }
                // checkboxes absent when unchecked → keep preview honest
                ['show_qr_barcode', 'show_signature_box', 'show_batch_lot', 'show_gst_header_fields'].forEach((k) => {
                    if (!data.has(k)) qs.set(k, '0');
                });
                return qs.toString();
            }

            function reload() {
                frame.src = url + '?' + params();
            }

            form.addEventListener('change', function (event) {
                if (event.target.matches('[data-live], #doc_type')) {
                    clearTimeout(timer);
                    timer = setTimeout(reload, 150);
                }
            });
            document.getElementById('tpl-refresh').addEventListener('click', reload);
            reload();
        })();
    </script>
</x-app-layout>
