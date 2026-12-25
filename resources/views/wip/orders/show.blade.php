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
<x-app-layout title="WIP — {{ $order->order_number }}">
    <x-page-header
        title="{{ $order->order_number }}"
        subtitle="{{ $order->product?->name ?? 'Manufacturing order' }} · planned {{ $order->planned_quantity }} · {{ ucwords(str_replace('_', ' ', $order->status)) }}"
    >
        <x-slot name="actions">
            <a href="{{ route('wip.board.index') }}" class="btn-secondary">WIP board</a>
            @can('production.view')
                <a href="{{ route('production.orders.show', $order) }}" class="btn-secondary">Order</a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    @php
        $wipNext = match ($order->status) {
            'draft' => 'Not on the floor yet — start the order to post its planned quantity at stage one.',
            'in_progress' => 'The batch is on the floor. Record enters, transfers and outputs as work moves stage to stage — every change posts straight to the WIP ledger.',
            'completed' => 'Completed — every bucket was swept on close and this order has left the floor.',
            default => 'This order was cancelled, so nothing new will post against it.',
        };
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'in_progress' => 'In Progress', 'completed' => 'Completed']"
        :current="$order->status"
    />
    <x-next-action
        :message="$wipNext"
        :tone="$order->status === 'completed' ? 'success' : ($order->status === 'cancelled' ? 'warning' : 'info')"
    />

    @if (! $hasWip)
        <x-card title="Stage by stage">
            <x-empty
                title="This order has not put a batch on the floor yet"
                description="Starting the order posts its planned quantity at stage one — then every move shows up here."
                icon="inbox"
            />
        </x-card>
    @else
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-kpi label="Ageing on the floor" :value="$ageingDays.' day(s)'" hint="since the oldest open entry" />
            <x-kpi label="Positions holding WIP" :value="(string) count($balances)" hint="stage × department" />
            <x-kpi label="Stages" :value="(string) count($summary)" />
            <x-kpi label="Planned" :value="(string) $order->planned_quantity" :hint="$order->stockUnit?->code ?? null" />
        </div>

        <x-card title="Stage by stage" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Stage</th>
                        <th>Status</th>
                        <th class="text-right">Good</th>
                        <th class="text-right">Rework</th>
                        <th class="text-right">Rejected</th>
                        <th class="text-right">Scrap</th>
                        <th class="text-right">Positions</th>
                        <th class="text-right">Ageing (days)</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($summary as $stage)
                        <tr>
                            <td class="font-semibold">{{ $stage['name'] }}</td>
                            <td class="text-surface-soft">{{ ucwords(str_replace('_', ' ', $stage['status'])) }}</td>
                            <td class="text-right num">{{ $stage['good'] }}</td>
                            <td class="text-right num">{{ $stage['rework'] }}</td>
                            <td class="text-right num">{{ $stage['rejected'] }}</td>
                            <td class="text-right num">{{ $stage['scrap'] }}</td>
                            <td class="text-right num">{{ $stage['positions'] }}</td>
                            <td class="text-right num">{{ $stage['ageing_days'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="px-4 py-3 text-xs text-surface-soft">
                Equation behind every row: <span class="font-semibold text-surface-ink">good WIP = entered − moved out − output − rejected − scrapped</span>
                — the numbers are a running balance, always equal to the sum of the stock history rows behind them.
            </p>
        </x-card>

        <div class="mt-6">
            <x-card title="Positions (stage × department)" :pad="false">
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>Stage</th>
                            <th>Department</th>
                            <th class="text-right">Good</th>
                            <th class="text-right">Rework</th>
                            <th class="text-right">Rejected</th>
                            <th class="text-right">Scrap</th>
                            <th class="text-right">Ageing (days)</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($balances as $position)
                            <tr>
                                <td class="font-semibold">{{ $position['stage'] }}</td>
                                <td class="text-surface-soft">{{ $position['department'] }}</td>
                                <td class="text-right num">{{ $position['good'] }}</td>
                                <td class="text-right num">{{ $position['rework'] }}</td>
                                <td class="text-right num">{{ $position['rejected'] }}</td>
                                <td class="text-right num">{{ $position['scrap'] }}</td>
                                <td class="text-right num">{{ $position['ageing_days'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    @endif

    {{-- ------------------------------------------------ floor actions --}}
    @if ($isOpen)
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            @can('wip.create')
                {{-- The partial move (doc 12.4): stage → stage / department →
                     department, with a live before → change → after preview. --}}
                <x-card title="Move WIP (partial move)" class="lg:col-span-2"
                        subtitle="Move part of a batch from one position to another. The numbers below update as you type.">
                    <form method="post" action="{{ route('wip.transfers.store', $order) }}" class="space-y-4">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="transfer_from_stage" class="field-label">From stage <span class="text-rose-500">*</span></label>
                                <select id="transfer_from_stage" name="from_stage_id" class="field" required>
                                    <option value="">Choose a stage…</option>
                                    @foreach ($stageOptions as $stageOption)
                                        <option value="{{ $stageOption->id }}"
                                                data-stage-id="{{ $stageOption->production_stage_id ?? '' }}"
                                                data-department-id="{{ $stageOption->department_id ?? '' }}"
                                                @selected((string) old('from_stage_id') === (string) $stageOption->id)>
                                            {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('from_stage_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="transfer_from_department" class="field-label">From department</label>
                                <select id="transfer_from_department" name="from_department_id" class="field">
                                    <option value="">Stage's team (default)</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}"
                                                @selected((string) old('from_department_id') === (string) $department->id)>
                                            {{ $department->code }} — {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('from_department_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="transfer_to_stage" class="field-label">To stage <span class="text-rose-500">*</span></label>
                                <select id="transfer_to_stage" name="to_stage_id" class="field" required>
                                    <option value="">Choose a stage…</option>
                                    @foreach ($stageOptions as $stageOption)
                                        <option value="{{ $stageOption->id }}"
                                                data-stage-id="{{ $stageOption->production_stage_id ?? '' }}"
                                                data-department-id="{{ $stageOption->department_id ?? '' }}"
                                                @selected((string) old('to_stage_id') === (string) $stageOption->id)>
                                            {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('to_stage_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="transfer_to_department" class="field-label">To department</label>
                                <select id="transfer_to_department" name="to_department_id" class="field">
                                    <option value="">Stage's team (default)</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}"
                                                @selected((string) old('to_department_id') === (string) $department->id)>
                                            {{ $department->code }} — {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('to_department_id')" class="mt-1" />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="transfer_quantity" class="field-label">Quantity <span class="text-rose-500">*</span></label>
                                <input id="transfer_quantity" name="quantity" type="number" step="any" min="0"
                                       required value="{{ old('quantity') }}" class="field" placeholder="120">
                                <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2 lg:col-span-3">
                                <label for="transfer_notes" class="field-label">Note (optional)</label>
                                <input id="transfer_notes" name="notes" type="text" maxlength="500"
                                       value="{{ old('notes') }}" class="field" placeholder="Two trolleys handed to Dyeing">
                                <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                            </div>
                        </div>

                        {{-- live before → change → after (doc 12.4 wording) --}}
                        <p id="transfer_preview"
                           class="rounded-lg border border-surface-line bg-surface-muted/40 px-3.5 py-2.5 font-mono text-xs text-surface-soft"
                           aria-live="polite">Pick a stage and a quantity to see the move before you submit it.</p>

                        <div class="flex items-center gap-3 border-t border-surface-line pt-4">
                            <button type="submit" class="btn-primary">Move WIP</button>
                            <p class="text-xs text-surface-soft">Refused atomically if the source does not hold that much — nothing is written.</p>
                        </div>
                    </form>
                </x-card>

                {{-- Manual floor entry: batch onto the floor / back from a stage --}}
                <x-card title="Put a batch on the floor" subtitle="inward = a new batch arrives · return = material comes back from a previous stage.">
                    <form method="post" action="{{ route('wip.entries.store', $order) }}" class="space-y-4">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="entry_type" class="field-label">Entry type <span class="text-rose-500">*</span></label>
                                <select id="entry_type" name="type" class="field" required>
                                    <option value="inward" @selected(old('type', 'inward') === 'inward')>inward — new batch onto the floor</option>
                                    <option value="return" @selected(old('type') === 'return')>return — back from a previous stage</option>
                                </select>
                                <x-input-error :messages="$errors->get('type')" class="mt-1" />
                            </div>

                            <div>
                                <label for="entry_stage_id" class="field-label">Stage <span class="text-rose-500">*</span></label>
                                <select id="entry_stage_id" name="stage_id" class="field" required>
                                    <option value="">Choose a stage…</option>
                                    @foreach ($stageOptions as $stageOption)
                                        <option value="{{ $stageOption->id }}" @selected((string) old('stage_id') === (string) $stageOption->id)>
                                            {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('stage_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="entry_department_id" class="field-label">Department</label>
                                <select id="entry_department_id" name="department_id" class="field">
                                    <option value="">Stage's team (default)</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>
                                            {{ $department->code }} — {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="entry_quantity" class="field-label">Quantity <span class="text-rose-500">*</span></label>
                                <input id="entry_quantity" name="quantity" type="number" step="any" min="0"
                                       required value="{{ old('quantity') }}" class="field" placeholder="450">
                                <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
                            </div>

                            {{-- godown and location: two separate dependent picks,
                                 never one combined picker (doc §2.1) --}}
                            <div>
                                <label for="entry_godown_id" class="field-label">Godown (where it came from)</label>
                                <select id="entry_godown_id" name="godown_id" class="field">
                                    <option value="">Floor only — no godown</option>
                                    @foreach ($godowns as $godown)
                                        <option value="{{ $godown->id }}" @selected((string) old('godown_id') === (string) $godown->id)>
                                            {{ $godown->code }} — {{ $godown->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('godown_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="entry_location_id" class="field-label">Location (bin)</label>
                                <select id="entry_location_id" name="location_id" class="field">
                                    <option value="">Godown level (no bin)</option>
                                    @foreach ($godowns as $godown)
                                        @foreach ($godown->locations as $location)
                                            <option value="{{ $location->id }}"
                                                    data-godown="{{ $godown->id }}"
                                                    @selected((string) old('location_id') === (string) $location->id)>
                                                {{ $godown->code }} · {{ $location->code }} — {{ $location->name }}
                                            </option>
                                        @endforeach
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('location_id')" class="mt-1" />
                            </div>

                            <div class="sm:col-span-2">
                                <label for="entry_reason" class="field-label">Reason (optional)</label>
                                <input id="entry_reason" name="reason" type="text" maxlength="500"
                                       value="{{ old('reason') }}" class="field" placeholder="Found in stores after stock count">
                                <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                            </div>

                            <div class="sm:col-span-2">
                                <label for="entry_notes" class="field-label">Note (optional)</label>
                                <input id="entry_notes" name="notes" type="text" maxlength="500"
                                       value="{{ old('notes') }}" class="field" placeholder="Roll 4412, moisture checked">
                                <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                            </div>
                        </div>

                        <div class="border-t border-surface-line pt-4">
                            <button type="submit" class="btn-primary">Put on floor</button>
                        </div>
                    </form>
                </x-card>
            @endcan

            @can('wip.update')
                {{-- Signed correction: never edits a balance, always a new
                     ledger row with a mandatory reason (invariant I4). --}}
                <x-card title="Correct a balance" subtitle="+ found / − missing. The reason is stored with the correction.">
                    <form method="post" action="{{ route('wip.adjustments.store', $order) }}" class="space-y-4">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="adjustment_stage_id" class="field-label">Stage <span class="text-rose-500">*</span></label>
                                <select id="adjustment_stage_id" name="stage_id" class="field" required>
                                    <option value="">Choose a stage…</option>
                                    @foreach ($stageOptions as $stageOption)
                                        <option value="{{ $stageOption->id }}" @selected((string) old('stage_id') === (string) $stageOption->id)>
                                            {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('stage_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="adjustment_department_id" class="field-label">Department</label>
                                <select id="adjustment_department_id" name="department_id" class="field">
                                    <option value="">Stage's team (default)</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>
                                            {{ $department->code }} — {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                            </div>

                            <div>
                                <label for="adjustment_bucket" class="field-label">Bucket <span class="text-rose-500">*</span></label>
                                <select id="adjustment_bucket" name="bucket" class="field" required>
                                    <option value="good" @selected(old('bucket', 'good') === 'good')>good</option>
                                    <option value="rework" @selected(old('bucket') === 'rework')>rework</option>
                                    <option value="rejected" @selected(old('bucket') === 'rejected')>rejected</option>
                                    <option value="scrap" @selected(old('bucket') === 'scrap')>scrap</option>
                                </select>
                                <x-input-error :messages="$errors->get('bucket')" class="mt-1" />
                            </div>

                            <div>
                                <label for="adjustment_delta" class="field-label">Quantity change <span class="text-rose-500">*</span></label>
                                <input id="adjustment_delta" name="delta" type="number" step="any"
                                       required value="{{ old('delta') }}" class="field" placeholder="-1.5">
                                <p class="mt-1 text-xs text-surface-soft">Signed: + found, − missing. May not be zero.</p>
                                <x-input-error :messages="$errors->get('delta')" class="mt-1" />
                            </div>

                            <div class="sm:col-span-2">
                                <label for="adjustment_reason" class="field-label">Reason <span class="text-rose-500">*</span></label>
                                <input id="adjustment_reason" name="reason" type="text" maxlength="500"
                                       required value="{{ old('reason') }}" class="field" placeholder="Counted during floor walk — one roll short">
                                <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                            </div>

                            <div class="sm:col-span-2">
                                <label for="adjustment_notes" class="field-label">Note (optional)</label>
                                <input id="adjustment_notes" name="notes" type="text" maxlength="500"
                                       value="{{ old('notes') }}" class="field" placeholder="Recounted with the supervisor">
                                <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                            </div>
                        </div>

                        <div class="border-t border-surface-line pt-4">
                            <button type="submit" class="btn-primary">Post correction</button>
                        </div>
                    </form>
                </x-card>
            @endcan

                {{-- Quality decision: the quantity leaves good WIP into its
                     own bucket — tracked INDEPENDENTLY from good WIP
                     (doc §12.4), never folded into the good column. --}}
                @can('wip.create')
                    <x-card title="Record a rejection / rework / scrap">
                <p class="mb-3 text-sm text-surface-soft">
                    A <x-help-tip term="Rework" /> and a <x-help-tip term="Scrap" /> are two different decisions — both need a reason, and only scrap is written off for good.
                </p>
                            subtitle="Rejected, reworked and scrapped lots are tracked independently from good WIP — every decision gets its own row, its own bucket and a mandatory reason.">
                        <form method="post" action="{{ route('wip.rejections.store', $order) }}" class="space-y-4">
                            @csrf

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="rejection_stage_id" class="field-label">Stage <span class="text-rose-500">*</span></label>
                                    <select id="rejection_stage_id" name="stage_id" class="field" required>
                                        <option value="">Choose a stage…</option>
                                        @foreach ($stageOptions as $stageOption)
                                            <option value="{{ $stageOption->id }}" @selected((string) old('stage_id') === (string) $stageOption->id)>
                                                {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('stage_id')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="rejection_disposition" class="field-label">Decision <span class="text-rose-500">*</span></label>
                                    <select id="rejection_disposition" name="disposition" class="field" required>
                                        <option value="reject" @selected(old('disposition', 'reject') === 'reject')>reject — stays out of production</option>
                                        <option value="rework" @selected(old('disposition') === 'rework')>rework — may go back on the floor</option>
                                        <option value="scrap" @selected(old('disposition') === 'scrap')>scrap — leaves for good</option>
                                    </select>
                                    <x-input-error :messages="$errors->get('disposition')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="rejection_quantity" class="field-label">Quantity <span class="text-rose-500">*</span></label>
                                    <input id="rejection_quantity" name="quantity" type="number" step="any" min="0"
                                           required value="{{ old('quantity') }}" class="field" placeholder="5">
                                    <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="rejection_inspection_id" class="field-label">Linked inspection (optional)</label>
                                    <select id="rejection_inspection_id" name="inspection_id" class="field">
                                        <option value="">No inspection linked</option>
                                        @foreach ($inspections as $inspection)
                                            <option value="{{ $inspection->id }}" @selected((string) old('inspection_id') === (string) $inspection->id)>
                                                {{ $inspection->inspection_number }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('inspection_id')" class="mt-1" />
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="rejection_reason" class="field-label">Reason <span class="text-rose-500">*</span></label>
                                    <input id="rejection_reason" name="reason" type="text" maxlength="500"
                                           required value="{{ old('reason') }}" class="field" placeholder="Selvedge damage found at the frame">
                                    <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="rejection_notes" class="field-label">Note (optional)</label>
                                    <input id="rejection_notes" name="notes" type="text" maxlength="500"
                                           value="{{ old('notes') }}" class="field" placeholder="Roll 4412, defect photo attached above">
                                    <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                                </div>
                            </div>

                            <div class="border-t border-surface-line pt-4">
                                <button type="submit" class="btn-primary">Record decision</button>
                                <p class="mt-2 text-xs text-surface-soft">
                                    The quantity leaves good WIP immediately — no balance is ever edited,
                                    a new history row explains the change.
                                </p>
                            </div>
                        </form>
                    </x-card>
                @endcan

                {{-- One live assignment per order stage (doc 12.2). --}}
                @can('wip.update')
                    <x-card title="Hand a stage to a team"
                            subtitle="One live assignment per order stage: pending → in progress → blocked → completed.">
                        @if ($assignments !== [])
                            <div class="mb-4 overflow-x-auto">
                                <table class="erp-table">
                                    <thead>
                                    <tr>
                                        <th>Stage</th>
                                        <th>Team</th>
                                        <th>Who</th>
                                        <th>Status</th>
                                        <th>Set</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach ($assignments as $assignment)
                                        <tr>
                                            <td class="font-semibold">{{ $assignment['stage'] }}</td>
                                            <td class="text-surface-soft">{{ $assignment['department'] ?? "Stage's team" }}</td>
                                            <td>{{ $assignment['assignee'] ?? '—' }}</td>
                                            <td><span class="pill {{ $assignment['status_pill'] }}">{{ str_replace('_', ' ', $assignment['status']) }}</span></td>
                                            <td class="text-surface-soft">{{ $assignment['assigned_at'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <form method="post" action="{{ route('wip.assignments.store', $order) }}" class="space-y-4">
                            @csrf

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="assignment_stage_id" class="field-label">Stage <span class="text-rose-500">*</span></label>
                                    <select id="assignment_stage_id" name="stage_id" class="field" required>
                                        <option value="">Choose a stage…</option>
                                        @foreach ($stageOptions as $stageOption)
                                            <option value="{{ $stageOption->id }}" @selected((string) old('stage_id') === (string) $stageOption->id)>
                                                {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('stage_id')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="assignment_status" class="field-label">Status <span class="text-rose-500">*</span></label>
                                    <select id="assignment_status" name="status" class="field" required>
                                        <option value="pending" @selected(old('status', 'pending') === 'pending')>pending — waiting to start</option>
                                        <option value="in_progress" @selected(old('status') === 'in_progress')>in progress — being worked</option>
                                        <option value="blocked" @selected(old('status') === 'blocked')>blocked — stuck, needs help</option>
                                        <option value="completed" @selected(old('status') === 'completed')>completed — done</option>
                                    </select>
                                    <x-input-error :messages="$errors->get('status')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="assignment_department_id" class="field-label">Team</label>
                                    <select id="assignment_department_id" name="department_id" class="field">
                                        <option value="">Stage's team (default)</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>
                                                {{ $department->code }} — {{ $department->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                                </div>

                                <div>
                                    <label for="assignment_assigned_to" class="field-label">Who</label>
                                    <select id="assignment_assigned_to" name="assigned_to" class="field">
                                        <option value="">Nobody named yet</option>
                                        @foreach ($users as $user)
                                            <option value="{{ $user->id }}" @selected((string) old('assigned_to') === (string) $user->id)>
                                                {{ $user->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('assigned_to')" class="mt-1" />
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="assignment_notes" class="field-label">Note (optional)</label>
                                    <input id="assignment_notes" name="notes" type="text" maxlength="500"
                                           value="{{ old('notes') }}" class="field" placeholder="Shift B, frame 3">
                                    <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                                </div>
                            </div>

                            <div class="border-t border-surface-line pt-4">
                                <button type="submit" class="btn-primary">Save handover</button>
                                <p class="mt-2 text-xs text-surface-soft">Saving again on the same stage updates the one live assignment — never a second row.</p>
                            </div>
                        </form>
                    </x-card>
                @endcan
        </div>

        {{-- Stage inspection / rework notes: same attach-drop pattern as the
             job screen, reused over the production order (PLAN 2.1). --}}
        <x-attach-drop
            title="Stage inspection & rework notes"
            attachable-type="production_order"
            :attachable-id="$order->id"
            :attachments="$attachments"
            :store-route="route('production.attachments.store')"
            download-route="production.attachments.download"
            destroy-route="production.attachments.destroy"
            :can-upload="auth()->user()?->can('production.update') ?? false"
            :can-delete="auth()->user()?->can('production.update') ?? false"
        />
    @endif

    {{-- Quality history: visible even after the order closes — a rejection
         row is part of the story, never a temp state (doc §12.4). --}}
    @if ($rejections !== [])
        <div class="mt-6">
            <x-card title="Rejections on this order" :pad="false"
                    subtitle="Every rejected, reworked or scrapped lot with the reason that produced it — tracked independently from good WIP.">
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>Stage</th>
                            <th>Decision</th>
                            <th class="text-right">Quantity</th>
                            <th>Reason</th>
                            <th>Decided by</th>
                            <th>Next step</th>
                        </tr>
                        </thead>
                        <tbody>
                        @php
                            $positionIndex = [];
                            foreach ($balances as $position) {
                                $positionIndex[($position['stage_id'] ?? 'x').':'.($position['department_id'] ?? 'x')] = $position;
                            }
                        @endphp
                        @foreach ($rejections as $rejection)
                            @php
                                $held = $positionIndex[($rejection['stage_id'] ?? 'x').':'.($rejection['department_id'] ?? 'x')] ?? null;
                                $available = $held[(string) $rejection['disposition']] ?? 0;
                            @endphp
                            <tr>
                                <td class="font-semibold">
                                    {{ $rejection['stage'] }}
                                    @if ($rejection['department'] !== null)
                                        <span class="text-surface-soft">/ {{ $rejection['department'] }}</span>
                                    @endif
                                </td>
                                <td><span class="pill {{ $rejection['disposition_pill'] }}">{{ $rejection['disposition'] }}</span></td>
                                <td class="text-right num">{{ $rejection['quantity'] }}</td>
                                <td>
                                    {{ $rejection['reason'] }}
                                    @if ($rejection['notes'] !== null)
                                        <span class="block text-xs text-surface-soft">{{ $rejection['notes'] }}</span>
                                    @endif
                                </td>
                                <td class="text-surface-soft">
                                    {{ $rejection['decided_by'] ?? '—' }}
                                    @if ($rejection['decided_at'] !== null)
                                        <span class="block text-xs">{{ $rejection['decided_at'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($rejection['disposition'] === 'reject')
                                        <span class="text-xs text-surface-soft">Stays out of production — kept visible for the quality story.</span>
                                    @elseif (! $isOpen)
                                        <span class="text-xs text-surface-soft">Closed with the order.</span>
                                    @elseif (! auth()->user()?->can('wip.update'))
                                        <span class="text-xs text-surface-soft">
                                            {{ $rejection['disposition'] === 'rework' ? 'Rework waiting to go back on the floor.' : 'Scrap waiting to be confirmed.' }}
                                        </span>
                                    @elseif ($available <= 0)
                                        <span class="text-xs text-surface-soft">
                                            {{ $rejection['disposition'] === 'rework' ? 'Nothing left to send back.' : 'Nothing left to confirm.' }}
                                        </span>
                                    @else
                                        <form method="post" action="{{ route('wip.rejections.dispose', $rejection['id']) }}"
                                              class="flex flex-wrap items-center gap-2">
                                            @csrf
                                            @if ($rejection['disposition'] === 'rework')
                                                <input type="hidden" name="action" value="rework_back">
                                                <select name="target_stage_id" class="field w-auto" required>
                                                    <option value="">Send back to…</option>
                                                    @foreach ($stageOptions as $stageOption)
                                                        <option value="{{ $stageOption->id }}">
                                                            {{ $stageOption->sort_order }} — {{ $stageOption->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn-primary">Send back to good</button>
                                            @else
                                                <input type="hidden" name="action" value="confirm_scrap">
                                                <button type="submit" class="btn-primary">Confirm scrap</button>
                                            @endif
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    @endif

    @if ($isOpen || $hasWip)
        <script>
            (function () {
                const unit = @js($order->stockUnit?->code ?? 'unit');
                const positions = @js($positionsJson);
                const stages = @js($stageOptions->map(fn ($stage) => [
                    'id' => (string) $stage->id,
                    'name' => $stage->name,
                    'stage_id' => $stage->production_stage_id !== null ? (string) $stage->production_stage_id : '',
                    'department_id' => $stage->department_id !== null ? (string) $stage->department_id : '',
                ])->values());

                // Same NULL-safe key WipPostingService uses: stage|department.
                const key = (stageId, departmentId) =>
                    (stageId === '' || stageId === null || stageId === undefined ? 'x' : String(stageId)) + ':' +
                    (departmentId === '' || departmentId === null || departmentId === undefined ? 'x' : String(departmentId));

                const fmt = (value) => {
                    const rounded = Math.round(value * 1e6) / 1e6;
                    return String(rounded);
                };

                const stageById = (id) => stages.find((stage) => stage.id === String(id)) || null;

                const balanceAt = (stageId, departmentId) =>
                    positions[key(stageId, departmentId)] || { good: 0, rework: 0, rejected: 0, scrap: 0 };

                function updateTransferPreview() {
                    const preview = document.getElementById('transfer_preview');
                    if (!preview) return;

                    const fromSelect = document.getElementById('transfer_from_stage');
                    const toSelect = document.getElementById('transfer_to_stage');
                    const quantityInput = document.getElementById('transfer_quantity');
                    const fromDepartment = document.getElementById('transfer_from_department');
                    const toDepartment = document.getElementById('transfer_to_department');

                    const from = fromSelect ? stageById(fromSelect.value) : null;
                    const to = toSelect ? stageById(toSelect.value) : null;
                    const quantity = quantityInput ? parseFloat(quantityInput.value) : 0;

                    if (!from || !to || !quantity || quantity <= 0) {
                        preview.textContent = 'Pick a stage and a quantity to see the move before you submit it.';
                        return;
                    }

                    const fromPosition = balanceAt(
                        from.stage_id,
                        (fromDepartment && fromDepartment.value) || from.department_id,
                    );
                    const toPosition = balanceAt(
                        to.stage_id,
                        (toDepartment && toDepartment.value) || to.department_id,
                    );

                    let text = 'moving ' + fmt(quantity) + ' ' + unit + ': ' +
                        from.name + ' → ' + to.name + ' · ' +
                        from.name + ' ' + fmt(fromPosition.good) + ' → ' + fmt(fromPosition.good - quantity) + ' · ' +
                        to.name + ' ' + fmt(toPosition.good) + ' → ' + fmt(toPosition.good + quantity);

                    if (quantity > fromPosition.good) {
                        text += ' — ⚠ only ' + fmt(fromPosition.good) + ' good WIP there, the move will be refused';
                    }

                    preview.textContent = text;
                }

                ['transfer_from_stage', 'transfer_to_stage', 'transfer_from_department', 'transfer_to_department', 'transfer_quantity']
                    .forEach((id) => {
                        const element = document.getElementById(id);
                        if (element) {
                            element.addEventListener('change', updateTransferPreview);
                            element.addEventListener('input', updateTransferPreview);
                        }
                    });

                updateTransferPreview();

                // Godown → location: hide bins that belong to another godown
                // (each godown only offers its own locations).
                const godownSelect = document.getElementById('entry_godown_id');
                const locationSelect = document.getElementById('entry_location_id');

                if (godownSelect && locationSelect) {
                    godownSelect.addEventListener('change', function () {
                        const chosen = this.value;
                        locationSelect.querySelectorAll('option[data-godown]').forEach((option) => {
                            option.hidden = chosen !== '' && option.dataset.godown !== chosen;
                        });
                        const selected = locationSelect.querySelector('option:checked');
                        if (selected && selected.hidden) locationSelect.value = '';
                    });
                }
            })();
        </script>
    @endif
</x-app-layout>
