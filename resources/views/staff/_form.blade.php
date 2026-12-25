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
@php($staff = $staff ?? null)

<x-card title="Staff details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Code" name="code" :value="$staff?->code" required placeholder="WEAVER1"
                      hint="Uppercase, unique inside this company." />

        <x-text-field label="Name" name="name" :value="$staff?->name" required placeholder="Ramesh Kumar"
                      hint="The person's full name as the mill knows them." />

        <x-text-field label="Phone" name="phone" :value="$staff?->phone" placeholder="9000000001" />

        <x-text-field label="Designation" name="designation" :value="$staff?->designation" placeholder="Weaver"
                      hint="Job title — Weaver, Helper, Supervisor…" />

        <x-text-field label="Join date" name="join_date" type="date" :value="$staff?->join_date?->toDateString()" />

        <x-select-field label="Software login (optional)" name="user_id" :options="$userOptions"
                        :value="$staff?->user_id" placeholder="No login — floor worker"
                        hint="Link only if this person signs in to the ERP; their role is managed on the detail page." />

        <x-text-field label="Default basic salary" name="default_basic" type="number" step="0.01" min="0"
                      :value="$staff?->default_basic" placeholder="25000"
                      hint="Pre-fills monthly salary & bulk payroll generation." />

        <x-text-field label="Default allowances" name="default_allowances" type="number" step="0.01" min="0"
                      :value="$staff?->default_allowances" placeholder="0" />

        <x-text-field label="Bank / UPI hint (optional)" name="bank_account_hint" :value="$staff?->bank_account_hint"
                      placeholder="HDFC •••• 4321"
                      hint="Last 4 digits or UPI label for payroll reference." />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$staff ? $staff->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save staff member</button>
        <a href="{{ route('staff.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
