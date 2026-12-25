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
{{-- Recursive BOM explosion tree. $nodes = BomExplosionResult::tree level. --}}
@foreach ($nodes as $node)
    <tr>
        <td>
            <div @class(['flex items-center gap-2']) style="padding-left: {{ $depth * 1.25 }}rem">
                @if ($depth > 0)
                    <span class="text-surface-soft">↳</span>
                @endif
                <span class="font-semibold">{{ $node['component_product_code'] }}</span>
                <span class="text-xs text-surface-soft">{{ $node['component_product_name'] }}</span>
                @if ($node['component_variant_sku'])
                    <span class="pill pill-neutral">{{ $node['component_variant_sku'] }}</span>
                @endif
                @if ($node['is_optional'])
                    <span class="pill pill-warning">Optional</span>
                @endif
            </div>
        </td>
        <td class="text-xs">
            @if ($node['quantity_mode'] === 'formula')
                <span class="pill pill-info">Formula</span>
            @else
                <span class="pill pill-neutral">Fixed</span>
            @endif
        </td>
        <td class="font-mono text-xs">
            {{ rtrim(rtrim(number_format((float) $node['required_quantity'], 6, '.', ''), '0'), '.') }}
            {{ $node['unit_code'] }}
        </td>
        <td class="text-xs text-surface-soft">
            {{ rtrim(rtrim(number_format((float) $node['wastage_pct'], 6, '.', ''), '0'), '.') }}%
            (+{{ rtrim(rtrim(number_format((float) $node['wastage_amount'], 6, '.', ''), '0'), '.') }})
        </td>
        <td class="text-xs text-surface-soft">
            @if ($node['formula'])
                <span class="font-mono">{{ $node['formula']['expression_used'] }}</span>
                @if ($node['formula']['matched_condition_label'])
                    <span>· {{ $node['formula']['matched_condition_label'] }}</span>
                @endif
            @else
                —
            @endif
        </td>
        <td class="text-xs">
            @forelse ($node['substitutions'] as $sub)
                <div>
                    {{ $sub['substitute_product_code'] }}
                    → {{ rtrim(rtrim(number_format((float) $sub['required_quantity'], 6, '.', ''), '0'), '.') }} {{ $sub['unit_code'] }}
                </div>
            @empty
                <span class="text-surface-soft">—</span>
            @endforelse
        </td>
    </tr>

    @if (! empty($node['children']))
        @include('bom._tree', ['nodes' => $node['children'], 'depth' => $depth + 1])
    @endif
@endforeach
