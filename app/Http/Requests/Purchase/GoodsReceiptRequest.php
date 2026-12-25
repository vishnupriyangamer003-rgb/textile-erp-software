<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Http\Requests\Purchase;

use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $grn = $this->route('goods_receipt');

        return $grn === null || $grn->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'grn_number' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('goods_receipts', 'grn_number')->where('company_id', $companyId),
            ],
            'purchase_order_id' => [
                'nullable',
                'integer',
                Rule::exists('purchase_orders', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'supplier_id' => [
                'required_without:purchase_order_id',
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'receipt_date' => ['required', 'date'],
            'supplier_challan_no' => ['nullable', 'string', 'max:64'],
            'vehicle_no' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'post_now' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => [
                'nullable',
                'integer',
                Rule::exists('purchase_order_items', 'id')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'items.*.item_classification' => [
                'required_without:items.*.purchase_order_item_id',
                'nullable',
                'string',
                Rule::in(PurchaseOrderItem::CLASSIFICATIONS),
            ],
            'items.*.product_id' => [
                'required_without:items.*.purchase_order_item_id',
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.unit_id' => [
                'required_without:items.*.purchase_order_item_id',
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'items.*.received_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.accepted_quantity' => ['required', 'numeric', 'gte:0', 'max:1000000000'],
            'items.*.rejected_quantity' => ['nullable', 'numeric', 'gte:0', 'max:1000000000'],
            'items.*.held_quantity' => ['nullable', 'numeric', 'gte:0', 'max:1000000000'],
            'items.*.hold_reason' => ['nullable', 'string', 'max:255'],
            'items.*.rejection_reason' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.allocations' => ['nullable', 'array'],
            'items.*.allocations.*.godown_id' => [
                'required',
                'integer',
                Rule::exists('godowns', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.allocations.*.location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.allocations.*.department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.allocations.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.allocations.*.override_reason' => ['nullable', 'string', 'max:255'],
            'items.*.allocations.*.packages' => ['nullable', 'array'],
            'items.*.allocations.*.packages.*.package_code' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'items.*.allocations.*.packages.*.package_type_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'items.*.allocations.*.packages.*.quantity_type' => [
                'nullable',
                'string',
                Rule::in([InventoryPackage::QUANTITY_ACTUAL, InventoryPackage::QUANTITY_STANDARD]),
            ],
            'items.*.allocations.*.packages.*.standard_quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.allocations.*.packages.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.allocations.*.packages.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $companyId = app(CurrentCompany::class)->id();
            $items = $this->input('items', []);

            if (! is_array($items)) {
                return;
            }

            foreach ($items as $idx => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $productId = isset($line['product_id']) && $line['product_id'] !== null ? (int) $line['product_id'] : null;

                if ($productId === null && isset($line['purchase_order_item_id']) && $line['purchase_order_item_id'] !== null) {
                    $productId = PurchaseOrderItem::query()
                        ->where('id', (int) $line['purchase_order_item_id'])
                        ->where('company_id', $companyId)
                        ->value('product_id');
                }

                $variantId = isset($line['product_variant_id']) && $line['product_variant_id'] !== null ? (int) $line['product_variant_id'] : null;

                if ($productId !== null && $variantId !== null) {
                    $variantOk = ProductVariant::query()
                        ->where('id', $variantId)
                        ->where('company_id', $companyId)
                        ->where('product_id', $productId)
                        ->where('is_active', true)
                        ->exists();

                    if (! $variantOk) {
                        $validator->errors()->add(
                            "items.{$idx}.product_variant_id",
                            'The selected variant does not belong to the chosen product.',
                        );
                    }
                }

                $allocations = $line['allocations'] ?? [];
                if (! is_array($allocations)) {
                    continue;
                }

                foreach ($allocations as $aIdx => $alloc) {
                    if (! is_array($alloc)) {
                        continue;
                    }

                    $godownId = isset($alloc['godown_id']) && $alloc['godown_id'] !== null ? (int) $alloc['godown_id'] : null;
                    $locationId = isset($alloc['location_id']) && $alloc['location_id'] !== null ? (int) $alloc['location_id'] : null;

                    if ($locationId !== null && $godownId !== null) {
                        $locationOk = Location::query()
                            ->where('id', $locationId)
                            ->where('company_id', $companyId)
                            ->where('godown_id', $godownId)
                            ->where('is_active', true)
                            ->exists();

                        if (! $locationOk) {
                            $validator->errors()->add(
                                "items.{$idx}.allocations.{$aIdx}.location_id",
                                'The selected location does not belong to the chosen godown.',
                            );
                        }
                    }
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $grnNumber = $this->input('grn_number');
        if (is_string($grnNumber)) {
            $trimmed = strtoupper(trim($grnNumber));
            $this->merge(['grn_number' => $trimmed === '' ? null : $trimmed]);
        }

        foreach (['purchase_order_id', 'supplier_id', 'branch_id', 'supplier_challan_no', 'vehicle_no', 'notes'] as $nullableKey) {
            if ($this->input($nullableKey) === '') {
                $this->merge([$nullableKey => null]);
            }
        }

        $items = $this->input('items');
        if (is_array($items)) {
            $normalizedItems = [];
            foreach ($items as $idx => $line) {
                if (! is_array($line)) {
                    $normalizedItems[$idx] = $line;

                    continue;
                }

                foreach (['purchase_order_item_id', 'item_classification', 'product_id', 'product_variant_id', 'unit_id', 'hold_reason', 'rejection_reason', 'notes'] as $field) {
                    if (($line[$field] ?? null) === '') {
                        $line[$field] = null;
                    }
                }

                foreach (['accepted_quantity', 'rejected_quantity', 'held_quantity'] as $qtyField) {
                    if (($line[$qtyField] ?? null) === '' || ! array_key_exists($qtyField, $line)) {
                        $line[$qtyField] = 0;
                    }
                }

                if (isset($line['allocations']) && is_array($line['allocations'])) {
                    $normalizedAllocs = [];
                    foreach ($line['allocations'] as $aIdx => $alloc) {
                        if (! is_array($alloc)) {
                            $normalizedAllocs[$aIdx] = $alloc;

                            continue;
                        }

                        foreach (['location_id', 'department_id', 'override_reason'] as $aField) {
                            if (($alloc[$aField] ?? null) === '') {
                                $alloc[$aField] = null;
                            }
                        }

                        if (isset($alloc['packages']) && is_array($alloc['packages'])) {
                            $normalizedPkgs = [];
                            foreach ($alloc['packages'] as $pIdx => $pkg) {
                                if (! is_array($pkg)) {
                                    $normalizedPkgs[$pIdx] = $pkg;

                                    continue;
                                }

                                foreach (['package_code', 'standard_quantity', 'note'] as $pField) {
                                    if (($pkg[$pField] ?? null) === '') {
                                        $pkg[$pField] = null;
                                    }
                                }

                                $normalizedPkgs[$pIdx] = $pkg;
                            }
                            $alloc['packages'] = $normalizedPkgs;
                        }

                        $normalizedAllocs[$aIdx] = $alloc;
                    }
                    $line['allocations'] = $normalizedAllocs;

                    if ((float) ($line['accepted_quantity'] ?? 0) <= 0) {
                        $allEmptyPlaceholders = collect($line['allocations'])->every(function ($alloc): bool {
                            if (! is_array($alloc)) {
                                return false;
                            }

                            $isBlank = static fn (mixed $value): bool => $value === null || $value === '';

                            return $isBlank($alloc['godown_id'] ?? null)
                                && $isBlank($alloc['location_id'] ?? null)
                                && $isBlank($alloc['department_id'] ?? null)
                                && $isBlank($alloc['quantity'] ?? null)
                                && $isBlank($alloc['override_reason'] ?? null)
                                && empty($alloc['packages']);
                        });

                        if ($allEmptyPlaceholders) {
                            $line['allocations'] = [];
                        }
                    }
                }

                $normalizedItems[$idx] = $line;
            }

            $this->merge(['items' => $normalizedItems]);
        }
    }

    public function attributes(): array
    {
        return [
            'grn_number' => 'GRN number',
            'purchase_order_id' => 'purchase order',
            'supplier_id' => 'supplier',
            'branch_id' => 'branch',
            'receipt_date' => 'receipt date',
            'items' => 'receipt lines',
            'items.*.received_quantity' => 'received quantity',
            'items.*.accepted_quantity' => 'accepted quantity',
            'items.*.rejected_quantity' => 'rejected quantity',
            'items.*.held_quantity' => 'held quantity',
        ];
    }
}
