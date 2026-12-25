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
<div class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Card 1: Product Catalog Controls --}}
        <x-card title="Product Catalog Controls">
            <p class="mb-4 text-xs text-surface-soft">
                Control what {{ $company->name }} users can do in Masters → Products. Disabling an action hides its buttons and blocks direct submissions.
            </p>

            <form method="POST" action="{{ route('superadmin.studio.products.controls.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="space-y-2.5">
                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Allow creating products</div>
                            <div class="text-xs text-surface-soft">Company users can add new products in Masters.</div>
                        </div>
                        <input type="checkbox" name="allow_company_create" value="1"
                               @checked($productControls['allow_company_create'] ?? true)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>

                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Allow editing products</div>
                            <div class="text-xs text-surface-soft">Company users can update product names, codes, and attributes.</div>
                        </div>
                        <input type="checkbox" name="allow_company_edit" value="1"
                               @checked($productControls['allow_company_edit'] ?? true)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>

                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Allow deleting products</div>
                            <div class="text-xs text-surface-soft">Company users can delete unused products.</div>
                        </div>
                        <input type="checkbox" name="allow_company_delete" value="1"
                               @checked($productControls['allow_company_delete'] ?? true)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>

                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Allow custom product fields</div>
                            <div class="text-xs text-surface-soft">Show Super-Admin custom fields inside the product form.</div>
                        </div>
                        <input type="checkbox" name="allow_custom_products" value="1"
                               @checked($productControls['allow_custom_products'] ?? true)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>

                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Require barcode</div>
                            <div class="text-xs text-surface-soft">Make Barcode mandatory on all new or edited products.</div>
                        </div>
                        <input type="checkbox" name="require_barcode" value="1"
                               @checked($productControls['require_barcode'] ?? false)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>

                    <label class="flex items-center justify-between gap-3 rounded-lg border border-surface-line bg-surface-card p-3 text-sm">
                        <div>
                            <div class="font-medium text-surface-ink">Require category</div>
                            <div class="text-xs text-surface-soft">Make Category mandatory on all new or edited products.</div>
                        </div>
                        <input type="checkbox" name="require_category" value="1"
                               @checked($productControls['require_category'] ?? false)
                               class="h-4 w-4 rounded border-surface-line text-brand-600">
                    </label>
                </div>

                <div>
                    <label class="label" for="product_sku_prefix">Required SKU / Code Prefix (optional)</label>
                    <input id="product_sku_prefix" name="sku_prefix" type="text" maxlength="20"
                           value="{{ old('sku_prefix', $productControls['sku_prefix'] ?? '') }}"
                           placeholder="e.g. ARV-" class="field uppercase">
                    <p class="mt-1 text-xs text-surface-soft">When set, every product code created by company users must start with this prefix.</p>
                </div>

                <div>
                    <label class="label" for="product_controls_reason">Change reason (required)</label>
                    <input id="product_controls_reason" name="reason" type="text" required
                           placeholder="e.g. Enforce barcode and lock catalog edits" class="field">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Save product controls</button>
                </div>
            </form>
        </x-card>

        {{-- Card 2: Custom Product Builder --}}
        <x-card title="Custom Product Builder (Push to Company)">
            <p class="mb-4 text-xs text-surface-soft">
                Create a custom product directly for {{ $company->name }} — works even when company-side product creation is locked.
            </p>

            @if ($productTypes->isEmpty())
                <x-empty title="No product types yet" description="Create at least one product type in Masters before pushing custom products." icon="tag" />
            @else
                <form method="POST" action="{{ route('superadmin.studio.products.store', $company) }}" class="space-y-4">
                    @csrf

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="custom_product_type_id">Product Type</label>
                            <select id="custom_product_type_id" name="product_type_id" class="field" required>
                                <option value="">Select type…</option>
                                @foreach ($productTypes as $type)
                                    <option value="{{ $type->id }}" @selected((string) old('product_type_id') === (string) $type->id)>
                                        {{ $type->name }} ({{ $type->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="label" for="custom_category_id">Category (optional)</label>
                            <select id="custom_category_id" name="category_id" class="field">
                                <option value="">No category</option>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->id }}" @selected((string) old('category_id') === (string) $cat->id)>
                                        {{ $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="custom_product_code">Product Code</label>
                            <input id="custom_product_code" name="code" type="text" class="field uppercase" required
                                   value="{{ old('code') }}" placeholder="e.g. CUST-01">
                        </div>
                        <div>
                            <label class="label" for="custom_product_barcode">Barcode (optional)</label>
                            <input id="custom_product_barcode" name="barcode" type="text" class="field"
                                   value="{{ old('barcode') }}" placeholder="8901234567890">
                        </div>
                    </div>

                    <div>
                        <label class="label" for="custom_product_name">Product Name</label>
                        <input id="custom_product_name" name="name" type="text" class="field" required
                               value="{{ old('name') }}" placeholder="e.g. Custom Organic Poplin 40s">
                    </div>

                    <div>
                        <label class="label" for="custom_product_description">Description (optional)</label>
                        <textarea id="custom_product_description" name="description" rows="2" class="field"
                                  placeholder="Finish, GSM, weave, or buyer specification…">{{ old('description') }}</textarea>
                    </div>

                    <label class="inline-flex items-center gap-2 text-sm text-surface-ink">
                        <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-surface-line text-brand-600">
                        Active immediately
                    </label>

                    <div>
                        <label class="label" for="custom_product_reason">Reason (required)</label>
                        <input id="custom_product_reason" name="reason" type="text" class="field" required
                               placeholder="e.g. Provision custom buyer SKU for mill">
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary">Create custom product</button>
                    </div>
                </form>
            @endif
        </x-card>
    </div>

    {{-- Card 3: Company Product Catalog --}}
    <x-card title="Company Products ({{ $companyProducts->count() }})" :pad="false">
        @if ($companyProducts->isEmpty())
            <x-empty title="No products yet" description="Use the Custom Product Builder above to provision the first product." icon="tag" />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th class="text-right">Quick Control</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($companyProducts as $prod)
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $prod->code }}</td>
                            <td>
                                <div class="font-medium text-surface-ink">{{ $prod->name }}</div>
                                @if ($prod->barcode)
                                    <div class="font-mono text-[11px] text-surface-soft">Barcode: {{ $prod->barcode }}</div>
                                @endif
                            </td>
                            <td class="text-xs text-surface-soft">{{ $prod->productType?->name ?? '—' }}</td>
                            <td class="text-xs text-surface-soft">{{ $prod->category?->name ?? '—' }}</td>
                            <td>
                                @if ($prod->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('superadmin.studio.products.toggle', [$company, $prod]) }}" class="inline-flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="reason" value="Studio quick product status toggle">
                                    <button type="submit" class="btn-secondary !py-1 !px-2.5 !text-xs">
                                        {{ $prod->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
