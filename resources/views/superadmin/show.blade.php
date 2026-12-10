<x-app-layout :title="'Super-Admin · ' . $company->name">
    <x-page-header
        :title="'Super-Admin Control · ' . $company->name"
        :subtitle="'Company code: ' . $company->code . ' — Changes apply immediately and write an immutable row to x_control_audits.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.studio.show', $company) }}" class="btn-primary">Software Studio</a>
                <a href="{{ route('superadmin.templates.show', $company) }}" class="btn-secondary">Print Templates</a>
                <a href="{{ route('superadmin.index') }}" class="btn-secondary">All companies</a>
            </div>
        </x-slot>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- 1. Business Model & Operational Status --}}
        <x-card title="1. Business Mode & Operational Freeze (x_business_profiles)">
            <form method="POST" action="{{ route('superadmin.profile.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="business_mode">Business mode</label>
                        <select id="business_mode" name="business_mode" class="field">
                            @foreach ($businessModes as $key => $label)
                                <option value="{{ $key }}" @selected($controls['business_mode'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="operational_status">Operational status</label>
                        <select id="operational_status" name="operational_status" class="field">
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected($controls['operational_status'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="label" for="min_bulk_order_qty">Minimum bulk / B2B order qty (optional)</label>
                    <input id="min_bulk_order_qty" name="min_bulk_order_qty" type="number" step="0.000001" min="0"
                           value="{{ old('min_bulk_order_qty', $controls['min_bulk_order_qty']) }}" class="field">
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_pack_only_dispatch" value="1"
                               @checked($controls['require_pack_only_dispatch']) class="rounded border-surface-line">
                        <span>Require pack/bale-only dispatch (B2B bulk rule)</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_partner_approval" value="1"
                               @checked($controls['require_partner_approval']) class="rounded border-surface-line">
                        <span>Require partner approval before confirming orders</span>
                    </label>
                </div>

                <div>
                    <label class="label" for="profile_reason">Change reason (required)</label>
                    <input id="profile_reason" name="reason" type="text" required placeholder="e.g. Enable B2B wholesale mode" class="field">
                </div>

                <button type="submit" class="btn-primary">Save business profile</button>
            </form>
        </x-card>

        {{-- 2. Tenant Quotas & Limits --}}
        <x-card title="2. Tenant Limits & Quotas (x_tenant_limits)">
            <form method="POST" action="{{ route('superadmin.limits.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="max_users">Max users</label>
                        <input id="max_users" name="max_users" type="number" min="0"
                               value="{{ old('max_users', $controls['limits']['max_users']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_branches">Max branches</label>
                        <input id="max_branches" name="max_branches" type="number" min="0"
                               value="{{ old('max_branches', $controls['limits']['max_branches']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_godowns">Max godowns</label>
                        <input id="max_godowns" name="max_godowns" type="number" min="0"
                               value="{{ old('max_godowns', $controls['limits']['max_godowns']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_products">Max products</label>
                        <input id="max_products" name="max_products" type="number" min="0"
                               value="{{ old('max_products', $controls['limits']['max_products']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_attachment_mb">Max attachment MB</label>
                        <input id="max_attachment_mb" name="max_attachment_mb" type="number" min="1"
                               value="{{ old('max_attachment_mb', $controls['limits']['max_attachment_mb']) }}" placeholder="Default" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_daily_orders">Max daily orders</label>
                        <input id="max_daily_orders" name="max_daily_orders" type="number" min="0"
                               value="{{ old('max_daily_orders', $controls['limits']['max_daily_orders']) }}" placeholder="Unlimited" class="field">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="allow_negative_stock_exception" value="1"
                           @checked($controls['limits']['allow_negative_stock_exception']) class="rounded border-surface-line">
                    <span>Allow authorised negative stock exception override</span>
                </label>

                <div>
                    <label class="label" for="limits_reason">Change reason (required)</label>
                    <input id="limits_reason" name="reason" type="text" required placeholder="e.g. Plan quota adjustment" class="field">
                </div>

                <button type="submit" class="btn-primary">Save tenant limits</button>
            </form>
        </x-card>

        {{-- 3. Module Kill-Switches --}}
        <x-card title="3. Module Kill-Switches (x_module_toggles)">
            <form method="POST" action="{{ route('superadmin.modules.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="space-y-2.5">
                    @foreach ($toggleableModules as $key => $label)
                        @php($mod = $controls['modules'][$key] ?? ['is_enabled' => true, 'disabled_reason' => null])
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-line p-2.5 text-sm">
                            <label class="flex items-center gap-2 font-medium text-surface-ink">
                                <input type="checkbox" name="modules[{{ $key }}]" value="1"
                                       @checked($mod['is_enabled']) class="rounded border-surface-line">
                                <span>{{ $label }}</span>
                            </label>
                            <input type="text" name="disabled_reasons[{{ $key }}]"
                                   value="{{ $mod['disabled_reason'] }}"
                                   placeholder="Optional reason when off"
                                   class="field max-w-xs py-1 text-xs">
                        </div>
                    @endforeach
                </div>

                <div>
                    <label class="label" for="modules_reason">Change reason (required)</label>
                    <input id="modules_reason" name="reason" type="text" required placeholder="e.g. Toggle modules for tenant plan" class="field">
                </div>

                <button type="submit" class="btn-primary">Save module toggles</button>
            </form>
        </x-card>

        {{-- 4. Formal & Calculation Rule Overrides --}}
        <x-card title="4. Formal & Calculation Rule Overrides (x_rule_overrides)">
            <form method="POST" action="{{ route('superadmin.rules.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="max_wastage_pct">Max wastage % cap</label>
                        <input id="max_wastage_pct" name="max_wastage_pct" type="number" step="0.01" min="0" max="100"
                               value="{{ old('max_wastage_pct', $controls['rules']['max_wastage_pct']) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="formula_precision">Formula rounding precision (0–6)</label>
                        <input id="formula_precision" name="formula_precision" type="number" min="0" max="6"
                               value="{{ old('formula_precision', $controls['rules']['formula_precision']) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="po_prefix">PO prefix override</label>
                        <input id="po_prefix" name="po_prefix" type="text" maxlength="16"
                               value="{{ old('po_prefix', $controls['rules']['po_prefix']) }}" placeholder="PO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="mo_prefix">MO prefix override</label>
                        <input id="mo_prefix" name="mo_prefix" type="text" maxlength="16"
                               value="{{ old('mo_prefix', $controls['rules']['mo_prefix']) }}" placeholder="MO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="so_prefix">SO prefix override</label>
                        <input id="so_prefix" name="so_prefix" type="text" maxlength="16"
                               value="{{ old('so_prefix', $controls['rules']['so_prefix']) }}" placeholder="SO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="approval_qty_threshold">Approval qty threshold</label>
                        <input id="approval_qty_threshold" name="approval_qty_threshold" type="number" step="0.000001" min="0"
                               value="{{ old('approval_qty_threshold', $controls['rules']['approval_qty_threshold']) }}" class="field">
                    </div>
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_qc_before_issue" value="1"
                               @checked($controls['rules']['require_qc_before_issue']) class="rounded border-surface-line">
                        <span>Mandatory Quality Inspection before production issue</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="strict_reservation_before_dispatch" value="1"
                               @checked($controls['rules']['strict_reservation_before_dispatch']) class="rounded border-surface-line">
                        <span>Strict stock reservation required before dispatch</span>
                    </label>
                </div>

                <div>
                    <label class="label" for="rules_reason">Change reason (required)</label>
                    <input id="rules_reason" name="reason" type="text" required placeholder="e.g. Formal wastage & QC rule override" class="field">
                </div>

                <button type="submit" class="btn-primary">Save rule overrides</button>
            </form>
        </x-card>
    </div>

    {{-- Immutable x_control_audits trail --}}
    <x-card title="Recent Super-Admin Control Audits (x_control_audits)" class="mt-6">
        @if ($audits->isEmpty())
            <p class="text-sm text-surface-soft">No Super-Admin control changes recorded for this company yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-xs">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Area</th>
                            <th>Action</th>
                            <th>Actor</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($audits as $audit)
                            <tr>
                                <td class="whitespace-nowrap">{{ $audit->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td><span class="pill pill-info">{{ $audit->control_area }}</span></td>
                                <td>{{ $audit->action }}</td>
                                <td>{{ $audit->actor?->name ?? 'System' }}</td>
                                <td>{{ $audit->reason }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-card title="Trash Retention & Permanent JSON Backups" class="mb-6">
        <div class="grid gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('superadmin.retention.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="erp-label" for="trash_days">Trash retention duration (days)</label>
                    <input id="trash_days" name="trash_days" type="number" min="1" max="3650" required
                           value="{{ old('trash_days', $retentionDays) }}" class="erp-input">
                    <p class="mt-1 text-xs text-surface-soft">
                        Soft-deleted records older than this window with an existing JSON backup are eligible for <code>trash:purge</code>. JSON backup files are kept permanently on disk.
                    </p>
                </div>

                <div>
                    <label class="erp-label" for="retention_reason">Reason for change</label>
                    <input id="retention_reason" name="reason" type="text" required
                           placeholder="e.g. Extend retention window to 60 days per mill policy"
                           class="erp-input">
                </div>

                <button type="submit" class="btn btn-primary">Save retention policy</button>
            </form>

            <div>
                <h3 class="mb-2 text-sm font-semibold text-surface-ink">Saved Permanent JSON Backups ({{ $trashBackups->count() }})</h3>
                @if ($trashBackups->isEmpty())
                    <p class="text-sm text-surface-soft">No permanent trash backups saved yet for this company.</p>
                @else
                    <div class="max-h-60 overflow-y-auto rounded-lg border border-surface-line">
                        <table class="erp-table">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>File</th>
                                    <th>Saved</th>
                                    <th class="text-right">Download</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($trashBackups as $backup)
                                    <tr>
                                        <td><span class="pill pill-info">{{ $backup['type_label'] }}</span></td>
                                        <td class="font-mono text-xs">{{ $backup['filename'] }}</td>
                                        <td class="text-xs text-surface-soft">{{ $backup['last_modified'] }}</td>
                                        <td class="text-right">
                                            <a href="{{ route('superadmin.backups.download', [$company, 'file' => $backup['relative']]) }}"
                                               class="btn btn-sm btn-secondary">
                                                JSON
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </x-card>
</x-app-layout>
