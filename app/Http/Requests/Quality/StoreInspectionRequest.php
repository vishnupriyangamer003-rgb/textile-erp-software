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

namespace App\Http\Requests\Quality;

use App\Models\GoodsReceiptItem;
use App\Models\QualityStandard;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Start a quality inspection on a lot.
 *
 * Every lot link is optional individually but at least one is mandatory —
 * otherwise the record could not later authorise a disposition (PLAN §Phase 6:
 * direct GRN/lot → Inspection → Disposition). Quantities are the *scope* of the
 * inspection; the disjoint `inspected = accepted + rejected + held` partition
 * is only enforced once the inspection is completed, because a draft has not
 * decided anything yet.
 */
class StoreInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(CurrentCompany::class)->isSet();
    }

    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'quality_standard_id' => [
                'nullable',
                'integer',
                Rule::exists('quality_standards', 'id')->where('company_id', $companyId),
            ],
            'inspection_stage' => ['sometimes', 'string', Rule::in(QualityStandard::STAGES)],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId),
            ],
            'goods_receipt_id' => [
                'nullable',
                'integer',
                Rule::exists('goods_receipts', 'id')->where('company_id', $companyId),
            ],
            'goods_receipt_item_id' => [
                'nullable',
                'integer',
                Rule::exists('goods_receipt_items', 'id')->where('company_id', $companyId),
            ],
            'product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $companyId),
            ],
            'product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('company_id', $companyId),
            ],
            'inventory_package_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_packages', 'id')->where('company_id', $companyId),
            ],
            'lot_reference' => ['nullable', 'string', 'max:64'],
            'inspected_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('is_active', true),
            ],
            'accepted_quantity' => ['nullable', 'numeric', 'gte:0', 'max:1000000000'],
            'rejected_quantity' => ['nullable', 'numeric', 'gte:0', 'max:1000000000'],
            'held_quantity' => ['nullable', 'numeric', 'gte:0', 'max:1000000000'],
            'defect_summary' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $linked = array_filter([
                'goods_receipt_id' => $this->input('goods_receipt_id'),
                'goods_receipt_item_id' => $this->input('goods_receipt_item_id'),
                'product_id' => $this->input('product_id'),
                'inventory_package_id' => $this->input('inventory_package_id'),
                'lot_reference' => $this->input('lot_reference'),
            ], fn ($value) => $value !== null && $value !== '');

            if ($linked === []) {
                $validator->errors()->add(
                    'lot_reference',
                    'Point the inspection at a lot: pick a receipt, a receipt line, a package or type a batch reference.',
                );
            }

            // A receipt line and its parent receipt must agree, otherwise the
            // "narrowest link wins" rule in QualityService would silently pick
            // the line and ignore a contradictory header.
            $lineId = $this->input('goods_receipt_item_id');
            $grnId = $this->input('goods_receipt_id');

            if ($lineId !== null && $lineId !== '' && $grnId !== null && $grnId !== '') {
                $lineGrnId = GoodsReceiptItem::query()->where('id', (int) $lineId)->value('goods_receipt_id');

                if ($lineGrnId !== null && (int) $lineGrnId !== (int) $grnId) {
                    $validator->errors()->add('goods_receipt_id', 'That receipt line belongs to a different goods receipt.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (['quality_standard_id', 'branch_id', 'goods_receipt_id', 'goods_receipt_item_id', 'product_id', 'product_variant_id', 'inventory_package_id', 'lot_reference', 'defect_summary', 'notes'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        foreach (['accepted_quantity', 'rejected_quantity', 'held_quantity'] as $key) {
            if ($this->input($key) === '' || $this->input($key) === null) {
                $this->merge([$key => 0]);
            }
        }
    }

    public function attributes(): array
    {
        return [
            'quality_standard_id' => 'quality standard',
            'goods_receipt_id' => 'goods receipt',
            'goods_receipt_item_id' => 'receipt line',
            'inventory_package_id' => 'package',
            'lot_reference' => 'batch reference',
            'inspected_quantity' => 'inspected quantity',
            'unit_id' => 'unit',
        ];
    }
}
