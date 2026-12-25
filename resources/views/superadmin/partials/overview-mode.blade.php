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
    {{-- Business Model & Operational Status --}}
    <x-card title="Business Mode & Operational Freeze (x_business_profiles)">
        <form method="POST" action="{{ route('superadmin.profile.update', $company) }}" class="space-y-4">
            @csrf
            @method('PUT')
            @if (!empty($studioTab))
                <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
            @endif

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

            <div class="space-y-2 text-sm">
                <label class="flex items-start gap-2">
                    {{-- hidden 0 first: an unchecked box must post allow_crud=0, not vanish from the request --}}
                    <input type="hidden" name="allow_crud" value="0">
                    <input type="checkbox" name="allow_crud" value="1"
                           @checked(old('allow_crud', $controls['allow_crud'])) class="mt-0.5 rounded border-surface-line">
                    <span>
                        Allow Create / Edit / Delete (CRUD) for this company
                        <span class="block text-xs text-surface-soft">
                            Turn OFF for display-only mode: Create/Edit/Delete buttons disappear and writes are
                            refused, while viewing, reports, printing and CSV/PDF export keep working.
                        </span>
                    </span>
                </label>
            </div>

            <div>
                <label class="label" for="profile_reason">Change reason (required)</label>
                <input id="profile_reason" name="reason" type="text" required placeholder="e.g. Enable B2B wholesale mode" class="field">
            </div>

            <button type="submit" class="btn-primary">Save business profile</button>
        </form>
    </x-card>

    {{-- Company Snapshot Summary --}}
    <x-card title="Company Operational Snapshot">
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl border border-surface-line p-3.5">
                <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Company Code</p>
                <p class="mt-1 font-mono text-base font-bold text-surface-ink">{{ $company->code }}</p>
            </div>
            <div class="rounded-xl border border-surface-line p-3.5">
                <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Business Mode</p>
                <p class="mt-1 text-base font-bold text-surface-ink">{{ $businessModes[$controls['business_mode']] ?? $controls['business_mode'] }}</p>
            </div>
            <div class="rounded-xl border border-surface-line p-3.5">
                <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Operational Status</p>
                <p class="mt-1 text-base font-bold text-surface-ink">{{ $statuses[$controls['operational_status']] ?? $controls['operational_status'] }}</p>
            </div>
            <div class="rounded-xl border border-surface-line p-3.5">
                <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">CRUD Access</p>
                <p class="mt-1 text-base font-bold {{ $controls['allow_crud'] ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ $controls['allow_crud'] ? 'Enabled (Read & Write)' : 'Disabled (Display-Only)' }}
                </p>
            </div>
        </div>
        <p class="mt-4 text-xs text-surface-soft leading-relaxed">
            Every profile change writes an audit row to the platform activity log and takes effect across all branches and users of {{ $company->name }} immediately.
        </p>

        {{-- Phase 30 Lifecycle Actions: Suspend / Unsuspend + Offboard Export --}}
        @php($isSuspended = $controls['operational_status'] === 'suspended' || $company->suspended_at !== null)
        <div class="mt-5 space-y-4 border-t border-surface-line pt-4">
            @if ($isSuspended)
                <form method="POST" action="{{ route('superadmin.unsuspend', $company) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    @method('PUT')
                    @if (!empty($studioTab))
                        <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                    @endif
                    <div class="flex-1 min-w-[200px]">
                        <label class="label" for="studio_unsuspend_reason">Resume reason</label>
                        <input id="studio_unsuspend_reason" name="reason" type="text" required maxlength="500" placeholder="Reason to unsuspend" class="field">
                    </div>
                    <button type="submit" class="btn-primary">Unsuspend</button>
                </form>
            @else
                <form method="POST" action="{{ route('superadmin.suspend', $company) }}" class="flex flex-wrap items-end gap-2"
                      data-confirm="Suspend {{ $company->name }}? Sign-ins and writes will be blocked immediately.">
                    @csrf
                    @method('PUT')
                    @if (!empty($studioTab))
                        <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                    @endif
                    <div class="flex-1 min-w-[200px]">
                        <label class="label" for="studio_suspend_reason">Suspend reason</label>
                        <input id="studio_suspend_reason" name="reason" type="text" required maxlength="500" placeholder="Reason to suspend" class="field">
                    </div>
                    <button type="submit" class="btn-danger">Suspend</button>
                </form>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <span class="text-xs text-surface-soft">Export all company-scoped tables as JSON (secrets excluded):</span>
                <a href="{{ route('superadmin.offboard.export', $company) }}" class="btn-secondary">Download offboarding JSON</a>
            </div>
        </div>
    </x-card>
</div>
