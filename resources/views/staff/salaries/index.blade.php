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
<x-app-layout title="Employee Salaries">
    <x-page-header
        title="Employee Salaries"
        subtitle="Monthly payroll register — generate salaries from staff defaults, record payouts, and print payslips."
    >
        <x-slot name="actions">
            <a href="{{ route('staff.index') }}" class="btn-secondary">Staff directory</a>
            @can('staff.create')
                <form method="post" action="{{ route('staff.salaries.generate') }}" class="inline">
                    @csrf
                    <input type="hidden" name="period_ym" value="{{ $period }}">
                    <button type="submit"
                            class="btn-primary"
                            data-confirm="Generate {{ $period }} salary rows for {{ $eligibleForGenerate }} active staff member(s) with default basic salary?">
                        <x-icon name="plus" :size="16" /> Generate {{ $period }} payroll
                        @if ($eligibleForGenerate > 0)
                            ({{ $eligibleForGenerate }})
                        @endif
                    </button>
                </form>
            @endcan
        </x-slot>
    </x-page-header>

    @if ($errors->any())
        <ul class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    {{-- Monthly KPI Strip --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Total Net Payroll</p>
            <p class="mt-1 font-mono text-xl font-bold text-surface-ink">{{ number_format($summary['total_net'], 2) }}</p>
            <p class="mt-0.5 text-xs text-surface-soft">{{ $summary['count'] }} employee(s) in {{ $period }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Basic + Allowances</p>
            <p class="mt-1 font-mono text-xl font-bold text-surface-ink">
                {{ number_format($summary['total_basic'] + $summary['total_allowances'], 2) }}
            </p>
            <p class="mt-0.5 text-xs text-surface-soft">
                Deductions: {{ number_format($summary['total_deductions'], 2) }}
            </p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Paid</p>
            <p class="mt-1 text-xl font-bold text-emerald-600">{{ $summary['paid_count'] }}</p>
            <p class="mt-0.5 text-xs text-surface-soft">Marked paid in {{ $period }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Pending Payout</p>
            <p class="mt-1 text-xl font-bold {{ $summary['unpaid_count'] > 0 ? 'text-amber-600' : 'text-surface-ink' }}">
                {{ $summary['unpaid_count'] }}
            </p>
            <p class="mt-0.5 text-xs text-surface-soft">
                {{ $pendingStaff->count() }} active staff without {{ $period }} row
            </p>
        </div>
    </div>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="field-label" for="period_ym">Month</label>
                    <input id="period_ym" type="month" name="period_ym" value="{{ $period }}" class="field py-1.5">
                </div>
                <div>
                    <label class="field-label" for="status">Status</label>
                    <select id="status" name="status" class="field py-1.5">
                        <option value="all" @selected($status === 'all')>All</option>
                        <option value="paid" @selected($status === 'paid')>Paid</option>
                        <option value="unpaid" @selected($status === 'unpaid')>Unpaid</option>
                    </select>
                </div>
                <div class="min-w-52 flex-1">
                    <label class="field-label" for="q">Search employee</label>
                    <input id="q" type="search" name="q" value="{{ $term }}"
                           placeholder="Name, code, designation…" class="field py-1.5">
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="btn-secondary">Filter</button>
                    @if ($term !== '' || $status !== 'all')
                        <a href="{{ route('staff.salaries.index', ['period_ym' => $period]) }}" class="btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        @if ($salaries->isEmpty())
            <x-empty
                title="No salary rows for {{ $period }}"
                description="Set default basic salaries on staff profiles and click Generate Payroll, or add a salary from an employee's detail page."
                icon="user"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Designation</th>
                        <th class="text-right">Basic</th>
                        <th class="text-right">Allowances</th>
                        <th class="text-right">Deductions</th>
                        <th class="text-right">Net</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($salaries as $salary)
                        <tr x-data="{ editing: false }">
                            <td>
                                <a href="{{ route('staff.show', $salary->staff) }}"
                                   class="font-semibold text-brand-600 hover:underline">
                                    {{ $salary->staff->name }}
                                </a>
                                <div class="font-mono text-[11px] text-surface-soft">{{ $salary->staff->code }}</div>
                            </td>
                            <td class="text-sm text-surface-soft">{{ $salary->staff->designation ?? '—' }}</td>
                            <td class="text-right font-mono text-sm">{{ number_format((float) $salary->basic, 2) }}</td>
                            <td class="text-right font-mono text-sm">{{ number_format((float) $salary->allowances, 2) }}</td>
                            <td class="text-right font-mono text-sm">{{ number_format((float) $salary->deductions, 2) }}</td>
                            <td class="text-right font-mono text-sm font-bold">{{ number_format((float) $salary->net, 2) }}</td>
                            <td>
                                @if ($salary->paid_on)
                                    <span class="badge-green">Paid {{ $salary->paid_on->format('d M Y') }}</span>
                                @else
                                    <span class="badge-amber">Unpaid</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <a href="{{ route('staff.salaries.payslip', [$salary->staff, $salary]) }}"
                                       target="_blank"
                                       class="btn-ghost px-2 py-1 text-xs">
                                        Payslip
                                    </a>

                                    @can('staff.update')
                                        @if ($salary->paid_on === null)
                                            <form method="post" action="{{ route('staff.salaries.mark-paid', [$salary->staff, $salary]) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="btn-secondary px-2 py-1 text-xs">
                                                    Mark paid
                                                </button>
                                            </form>
                                        @endif
                                        <button type="button" @click="editing = ! editing" class="btn-ghost px-2 py-1 text-xs">
                                            Edit
                                        </button>
                                    @endcan

                                    @can('staff.delete')
                                        @if ($salary->paid_on === null)
                                            <form method="post" action="{{ route('staff.salaries.destroy', [$salary->staff, $salary]) }}" class="inline">
                                                @csrf
                                                @method('delete')
                                                <button type="submit"
                                                        data-confirm="Remove {{ $salary->period_ym }} salary row for {{ $salary->staff->name }}?"
                                                        class="btn-ghost px-2 py-1 text-xs text-rose-600">
                                                    Delete
                                                </button>
                                            </form>
                                        @endif
                                    @endcan
                                </div>

                                @can('staff.update')
                                    <form x-show="editing" x-cloak method="post"
                                          action="{{ route('staff.salaries.update', [$salary->staff, $salary]) }}"
                                          class="mt-3 grid gap-2 rounded-xl border border-surface-line bg-surface-muted/40 p-3 text-left sm:grid-cols-5">
                                        @csrf
                                        @method('put')
                                        <div>
                                            <label class="field-label">Basic</label>
                                            <input type="number" step="0.01" min="0" name="basic"
                                                   value="{{ $salary->basic }}" class="field py-1 text-xs" required>
                                        </div>
                                        <div>
                                            <label class="field-label">Allowances</label>
                                            <input type="number" step="0.01" min="0" name="allowances"
                                                   value="{{ $salary->allowances }}" class="field py-1 text-xs">
                                        </div>
                                        <div>
                                            <label class="field-label">Deductions</label>
                                            <input type="number" step="0.01" min="0" name="deductions"
                                                   value="{{ $salary->deductions }}" class="field py-1 text-xs">
                                        </div>
                                        <div>
                                            <label class="field-label">Paid on</label>
                                            <input type="date" name="paid_on"
                                                   value="{{ $salary->paid_on?->toDateString() }}" class="field py-1 text-xs">
                                        </div>
                                        <div class="flex items-end gap-1">
                                            <button type="submit" class="btn-primary px-3 py-1 text-xs">Save</button>
                                            <button type="button" @click="editing = false" class="btn-ghost px-2 py-1 text-xs">Cancel</button>
                                        </div>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $salaries->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
