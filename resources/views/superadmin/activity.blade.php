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
<x-app-layout title="Activity log">
    <x-page-header
        title="Activity log"
        subtitle="Every platform decision and business change from the last 3 months, newest first. Both trails are written once — this screen never writes."
    >
        <x-slot name="actions">
            <a href="{{ route('superadmin.index') }}" class="btn-secondary">Control Plane</a>
            @php($exportQuery = collect($filters)->only(['q', 'user_id', 'company_id', 'action', 'area', 'date_from', 'date_to'])->filter(fn ($value) => filled($value))->all())
            <a href="{{ route('superadmin.activity', array_merge($exportQuery, ['export' => 'csv'])) }}" class="btn-secondary">
                Export CSV
            </a>
        </x-slot>
    </x-page-header>

    <form method="GET" action="{{ route('superadmin.activity') }}" class="mb-5">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="label" for="act_q">Free text</label>
                <input id="act_q" name="q" type="search" value="{{ $filters['q'] }}"
                       placeholder="Reason, action, person, company…" class="field">
            </div>

            <div>
                <label class="label" for="act_user_id">Person</label>
                <select id="act_user_id" name="user_id" class="field">
                    <option value="">Anyone</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected($filters['user_id'] === $user->id)>
                            {{ $user->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="act_company_id">Company</label>
                <select id="act_company_id" name="company_id" class="field">
                    <option value="">All companies</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected($filters['company_id'] === $company->id)>
                            {{ $company->code }} — {{ $company->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="act_action">Action</label>
                <select id="act_action" name="action" class="field">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="act_area">Area</label>
                <select id="act_area" name="area" class="field">
                    <option value="">All areas</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area }}" @selected($filters['area'] === $area)>{{ $area }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="act_date_from">From</label>
                <input id="act_date_from" name="date_from" type="date" value="{{ $filters['date_from'] }}" class="field">
            </div>

            <div>
                <label class="label" for="act_date_to">To</label>
                <input id="act_date_to" name="date_to" type="date" value="{{ $filters['date_to'] }}" class="field">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary flex-1 justify-center">Apply</button>
                <a href="{{ route('superadmin.activity') }}" class="btn-secondary">Reset</a>
            </div>
        </div>

        <p class="mt-3 text-xs text-surface-soft">
            Showing <strong>the last {{ \App\Support\SuperAdmin\SuperAdminActivityService::DEFAULT_WINDOW_DAYS }} days (3 months)</strong>
            unless you pick your own dates. “Area” is the control area for platform decisions
            (profile, limits, database…) or the record type for business changes (Product, SalesOrder…).
        </p>
    </form>

    <x-card :pad="false">
        @if ($rows->isEmpty())
            <x-empty
                title="No activity in this window"
                description="Nothing matched the selected filters. Widen the dates or clear a filter and try again."
                icon="history"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Who</th>
                            <th>Company</th>
                            <th>Action</th>
                            <th>Area</th>
                            <th>What changed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="whitespace-nowrap text-xs text-surface-soft">
                                    {{ \Illuminate\Support\Carbon::parse($row->occurred_at)->format('d M Y H:i:s') }}
                                </td>
                                <td class="text-sm">{{ $row->actor_name ?? 'System' }}</td>
                                <td class="text-sm">{{ $row->company_name ?? '—' }}</td>
                                <td>
                                    <span class="pill {{ $row->source === 'control' ? 'pill-warning' : 'pill-neutral' }}">
                                        {{ $row->source === 'control' ? 'Platform' : 'Business' }}
                                    </span>
                                    <span class="ml-1 font-mono text-xs">{{ $row->action }}</span>
                                </td>
                                <td class="font-mono text-xs">{{ $row->area ?? '—' }}</td>
                                <td class="max-w-xl text-xs text-surface-soft">{{ $row->summary }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $rows->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
