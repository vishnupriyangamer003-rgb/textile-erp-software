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
<x-app-layout title="Batch Costing">
    <x-page-header
        title="Batch / Production Costing"
        subtitle="Track material, labor, dyeing overhead, and scrap recovery to compute per-unit cost per production order."
    />

    <x-card :pad="false">
        <div class="overflow-x-auto">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Order #</th>
                    <th>Product</th>
                    <th class="text-right">Good / Planned</th>
                    <th class="text-right">Total Cost</th>
                    <th class="text-right">Unit Cost</th>
                    <th class="text-right">Update Costing</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($orders as $order)
                    @php($sheet = $sheets->get($order->id))
                    <tr x-data="{ open: false }">
                        <td class="font-mono font-semibold">{{ $order->order_number }}</td>
                        <td>{{ $order->product?->name ?? '—' }}</td>
                        <td class="text-right font-mono">
                            {{ number_format((float) ($order->received_good_quantity > 0 ? $order->received_good_quantity : $order->planned_quantity), 2) }}
                            {{ $order->stockUnit?->code ?? '' }}
                        </td>
                        <td class="text-right font-mono font-semibold">{{ $sheet ? number_format((float) $sheet->total_cost, 2) : '—' }}</td>
                        <td class="text-right font-mono font-bold text-brand-600">{{ $sheet ? number_format((float) $sheet->unit_cost, 4) : '—' }}</td>
                        <td class="text-right">
                            @can('finance.update')
                                <button type="button" @click="open = ! open" class="btn-secondary px-2 py-1 text-xs">
                                    {{ $sheet ? 'Edit cost' : 'Add cost' }}
                                </button>
                                <form x-show="open" x-cloak method="post" action="{{ route('finance.costing.store', $order) }}"
                                      class="mt-3 grid gap-2 rounded-xl border border-surface-line bg-surface-muted/40 p-3 text-left sm:grid-cols-6">
                                    @csrf
                                    <div>
                                        <label class="field-label">Material</label>
                                        <input type="number" step="0.01" min="0" name="material_cost" value="{{ $sheet?->material_cost ?? 0 }}" class="field py-1 text-xs" required>
                                    </div>
                                    <div>
                                        <label class="field-label">Labor</label>
                                        <input type="number" step="0.01" min="0" name="labor_cost" value="{{ $sheet?->labor_cost ?? 0 }}" class="field py-1 text-xs">
                                    </div>
                                    <div>
                                        <label class="field-label">Dye/Overhead</label>
                                        <input type="number" step="0.01" min="0" name="dyeing_overhead_cost" value="{{ $sheet?->dyeing_overhead_cost ?? 0 }}" class="field py-1 text-xs">
                                    </div>
                                    <div>
                                        <label class="field-label">Other</label>
                                        <input type="number" step="0.01" min="0" name="other_cost" value="{{ $sheet?->other_cost ?? 0 }}" class="field py-1 text-xs">
                                    </div>
                                    <div>
                                        <label class="field-label">Scrap Credit</label>
                                        <input type="number" step="0.01" min="0" name="scrap_recovery" value="{{ $sheet?->scrap_recovery ?? 0 }}" class="field py-1 text-xs">
                                    </div>
                                    <div class="flex items-end">
                                        <button type="submit" class="btn-primary px-3 py-1 text-xs">Save</button>
                                    </div>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-sm text-surface-soft">No production orders yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-surface-line px-4 py-3">{{ $orders->links() }}</div>
    </x-card>
</x-app-layout>
