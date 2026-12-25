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
<x-app-layout title="{{ $staff->name }} — Staff">
    <x-page-header
        title="{{ $staff->name }}"
        subtitle="{{ $staff->code }} · {{ $staff->designation ?? 'No designation' }} · Joined {{ $staff->join_date?->format('d M Y') ?? 'date not recorded' }} · {{ $staff->phone ?? 'No phone' }}"
    >
        <x-slot name="actions">
            <a href="{{ route('staff.index') }}" class="btn-secondary">Back to list</a>
            @can('staff.update')
                <a href="{{ route('staff.edit', $staff) }}"
                   data-modal-form
                   data-modal-title="Edit {{ $staff->code }}"
                   data-modal-subtitle="Profile and optional login link."
                   class="btn-secondary">
                    Edit profile
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <x-next-action
        message="Keep the profile current — salary and expense history are added from the panels below. Attach a login only if this person should sign in to TextileERP."
        tone="info"
    />

    @if ($errors->any())
        <ul class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        {{-- ------------------------------------------------------ profile --}}
        <div class="space-y-5">
            <x-card title="Profile">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Status</dt>
                        <dd>
                            @if ($staff->is_active)
                                <span class="pill pill-success">Active</span>
                            @else
                                <span class="pill pill-neutral">Inactive</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Company</dt>
                        <dd>{{ $staff->company?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Code</dt>
                        <dd class="font-mono font-semibold">{{ $staff->code }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Phone</dt>
                        <dd>{{ $staff->phone ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Join date</dt>
                        <dd>{{ $staff->join_date?->format('d M Y') ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Payroll rows</dt>
                        <dd>{{ $staff->salaries->count() }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="field-label">Expense rows</dt>
                        <dd>{{ $staff->expenses->count() }}</dd>
                    </div>
                </dl>
            </x-card>

            <x-card title="Software login">
                @if ($staff->user)
                    <p class="text-sm font-semibold">{{ $staff->user->name }}</p>
                    <p class="mt-0.5 text-xs text-surface-soft">{{ $staff->user->email }}</p>
                    <p class="mt-3 text-sm">
                        <span class="pill pill-warning">Role: {{ $currentRole ?? 'none' }}</span>
                    </p>
                @else
                    <p class="text-sm text-surface-soft">
                        No login — this person is tracked without ERP access. Link one via
                        <strong>Edit profile</strong> to manage a role here.
                    </p>
                @endif
            </x-card>
        </div>

        <div class="space-y-5 lg:col-span-2">
            {{-- --------------------------------------------------- role --}}
            @can('staff.update')
                @if ($staff->user)
                    <x-card title="Role assignment"
                            subtitle="The single role this login holds. Super-Admin is never granted from this screen.">
                        <form method="post" action="{{ route('staff.role.update', $staff) }}"
                              class="flex flex-wrap items-end gap-3">
                            @csrf
                            <div class="min-w-64 flex-1">
                                <x-select-field label="Role" name="role" :options="$roleOptions" :value="$currentRole" />
                            </div>
                            <button type="submit" class="btn-primary">Assign role</button>
                        </form>
                    </x-card>
                @endif
            @endcan

            {{-- ------------------------------------------------ salary --}}
            <x-card title="Salary history"
                    subtitle="One row per month — net = basic + allowances − deductions, computed on save.">
                @can('staff.create')
                    <form method="post" action="{{ route('staff.salaries.store', $staff) }}"
                          class="mb-4 grid gap-3 border-b border-surface-line pb-4 sm:grid-cols-2 lg:grid-cols-5">
                        @csrf
                        <div>
                            <label class="field-label" for="period_ym">Month <span class="text-rose-500">*</span></label>
                            <input id="period_ym" name="period_ym" type="month"
                                   value="{{ old('period_ym', now()->format('Y-m')) }}"
                                   class="field" required>
                        </div>
                        <div>
                            <label class="field-label" for="basic">Basic <span class="text-rose-500">*</span></label>
                            <input id="basic" name="basic" type="number" step="0.01" min="0"
                                   value="{{ old('basic', $staff->default_basic) }}" class="field" placeholder="25000" required>
                        </div>
                        <div>
                            <label class="field-label" for="allowances">Allowances</label>
                            <input id="allowances" name="allowances" type="number" step="0.01" min="0"
                                   value="{{ old('allowances', $staff->default_allowances) }}" class="field" placeholder="0">
                        </div>
                        <div>
                            <label class="field-label" for="deductions">Deductions</label>
                            <input id="deductions" name="deductions" type="number" step="0.01" min="0"
                                   value="{{ old('deductions') }}" class="field" placeholder="0">
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="btn-primary w-full justify-center">Add salary</button>
                        </div>
                    </form>
                @endcan

                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>Month</th>
                            <th class="text-right">Basic</th>
                            <th class="text-right">Allowances</th>
                            <th class="text-right">Deductions</th>
                            <th class="text-right">Net</th>
                            <th>Paid on</th>
                            <th>Recorded by</th>
                            <th class="text-right">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($staff->salaries as $salary)
                            <tr>
                                <td class="font-mono text-xs font-semibold">{{ $salary->period_ym }}</td>
                                <td class="text-right">{{ number_format((float) $salary->basic, 2) }}</td>
                                <td class="text-right">{{ number_format((float) $salary->allowances, 2) }}</td>
                                <td class="text-right">{{ number_format((float) $salary->deductions, 2) }}</td>
                                <td class="text-right font-semibold">{{ number_format((float) $salary->net, 2) }}</td>
                                <td class="text-sm">{{ $salary->paid_on?->format('d M Y') ?? '—' }}</td>
                                <td class="text-sm text-surface-soft">{{ $salary->creator?->name ?? '—' }}</td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('staff.salaries.payslip', [$staff, $salary]) }}" target="_blank" class="btn-ghost px-2 py-1 text-xs">Payslip</a>
                                        @can('staff.update')
                                            @if ($salary->paid_on === null)
                                                <form method="post" action="{{ route('staff.salaries.mark-paid', [$staff, $salary]) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="btn-secondary px-2 py-1 text-xs">Mark paid</button>
                                                </form>
                                            @endif
                                        @endcan
                                        @can('staff.delete')
                                            @if ($salary->paid_on === null)
                                                <form method="post" action="{{ route('staff.salaries.destroy', [$staff, $salary]) }}" class="inline">
                                                    @csrf
                                                    @method('delete')
                                                    <button type="submit"
                                                            data-confirm="Remove {{ $salary->period_ym }} salary row?"
                                                            class="btn-ghost px-2 py-1 text-xs text-rose-600">Delete</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-5 text-center text-sm text-surface-soft">
                                    No salary rows yet — add the first month above.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>

            {{-- ---------------------------------------------- expenses --}}
            <x-card title="Expenses" subtitle="Day-to-day spends against this person — advances, travel, medical…">
                @can('staff.create')
                    <form method="post" action="{{ route('staff.expenses.store', $staff) }}"
                          class="mb-4 grid gap-3 border-b border-surface-line pb-4 sm:grid-cols-2 lg:grid-cols-5">
                        @csrf
                        <div>
                            <label class="field-label" for="spent_on">When <span class="text-rose-500">*</span></label>
                            <input id="spent_on" name="spent_on" type="date"
                                   value="{{ old('spent_on', now()->toDateString()) }}"
                                   class="field" required>
                        </div>
                        <div>
                            <label class="field-label" for="category">Category <span class="text-rose-500">*</span></label>
                            <input id="category" name="category" list="expense-categories"
                                   value="{{ old('category') }}" class="field" placeholder="canteen" required>
                            <datalist id="expense-categories">
                                @foreach ($expenseCategories as $category)
                                    <option value="{{ $category }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div>
                            <label class="field-label" for="amount">Amount <span class="text-rose-500">*</span></label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01"
                                   value="{{ old('amount') }}" class="field" placeholder="120.50" required>
                        </div>
                        <div>
                            <label class="field-label" for="note">Note</label>
                            <input id="note" name="note" type="text" maxlength="255"
                                   value="{{ old('note') }}" class="field" placeholder="Optional">
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="btn-primary w-full justify-center">Record expense</button>
                        </div>
                    </form>
                @endcan

                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>When</th>
                            <th>Category</th>
                            <th class="text-right">Amount</th>
                            <th>Note</th>
                            <th>Recorded by</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($staff->expenses as $expense)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $expense->spent_on?->format('d M Y') }}</td>
                                <td><span class="pill pill-neutral">{{ $expense->category }}</span></td>
                                <td class="text-right font-semibold">{{ number_format((float) $expense->amount, 2) }}</td>
                                <td class="text-sm text-surface-soft">{{ $expense->note ?? '—' }}</td>
                                <td class="text-sm text-surface-soft">{{ $expense->creator?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-5 text-center text-sm text-surface-soft">
                                    No expenses recorded yet.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </div>
</x-app-layout>
