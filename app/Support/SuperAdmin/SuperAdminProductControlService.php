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

namespace App\Support\SuperAdmin;

use App\Models\Company;
use App\Models\Product;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XProductControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SuperAdminProductControlService
{
    public function __construct(
        private readonly SuperAdminControlResolver $resolver,
        private readonly SuperAdminStudioService $studioService,
    ) {}

    /**
     * Update per-company product catalog controls and record a Super-Admin audit row.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateControls(Company $company, array $data, User $actor, string $reason): XProductControl
    {
        $prefix = isset($data['sku_prefix']) && trim((string) $data['sku_prefix']) !== ''
            ? strtoupper(trim((string) $data['sku_prefix']))
            : null;

        $control = DB::transaction(function () use ($company, $data, $prefix, $actor, $reason): XProductControl {
            $before = $this->resolver->productControlsFor($company->id);

            $control = XProductControl::query()->updateOrCreate(
                ['company_id' => $company->id],
                [
                    'allow_company_create' => (bool) ($data['allow_company_create'] ?? false),
                    'allow_company_edit' => (bool) ($data['allow_company_edit'] ?? false),
                    'allow_company_delete' => (bool) ($data['allow_company_delete'] ?? false),
                    'allow_custom_products' => (bool) ($data['allow_custom_products'] ?? false),
                    'require_barcode' => (bool) ($data['require_barcode'] ?? false),
                    'require_category' => (bool) ($data['require_category'] ?? false),
                    'sku_prefix' => $prefix,
                    'updated_by' => $actor->id,
                ],
            );

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => 'product_controls',
                'action' => 'product_controls_updated',
                'before_state' => $before,
                'after_state' => [
                    'allow_company_create' => $control->allow_company_create,
                    'allow_company_edit' => $control->allow_company_edit,
                    'allow_company_delete' => $control->allow_company_delete,
                    'allow_custom_products' => $control->allow_custom_products,
                    'require_barcode' => $control->require_barcode,
                    'require_category' => $control->require_category,
                    'sku_prefix' => $control->sku_prefix,
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $control;
        });

        $this->resolver->forget($company->id);

        return $control;
    }

    /**
     * Create a custom product directly inside a tenant company from Software Studio.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $customFields
     */
    public function createCustomProduct(
        Company $company,
        array $data,
        array $customFields,
        User $actor,
        string $reason,
    ): Product {
        return DB::transaction(function () use ($company, $data, $customFields, $actor, $reason): Product {
            $product = Product::query()->create([
                'company_id' => $company->id,
                'product_type_id' => (int) $data['product_type_id'],
                'category_id' => ! empty($data['category_id']) ? (int) $data['category_id'] : null,
                'code' => strtoupper(trim((string) $data['code'])),
                'barcode' => ! empty($data['barcode']) ? trim((string) $data['barcode']) : null,
                'name' => trim((string) $data['name']),
                'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            if ($customFields !== []) {
                $this->studioService->saveEntityFieldValues($company->id, 'products', $product->id, $customFields);
            }

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => 'product_controls',
                'action' => 'custom_product_created',
                'before_state' => null,
                'after_state' => [
                    'product_id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'product_type_id' => $product->product_type_id,
                    'is_active' => $product->is_active,
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $product;
        });
    }

    /**
     * Toggle active/inactive status for a company product from Software Studio.
     */
    public function toggleProductStatus(Company $company, Product $product, User $actor, string $reason): Product
    {
        abort_unless((int) $product->company_id === (int) $company->id, 404);

        return DB::transaction(function () use ($company, $product, $actor, $reason): Product {
            $before = ['is_active' => (bool) $product->is_active];
            $product->update(['is_active' => ! $product->is_active]);

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => 'product_controls',
                'action' => 'custom_product_toggled',
                'before_state' => $before + ['product_id' => $product->id],
                'after_state' => ['product_id' => $product->id, 'is_active' => (bool) $product->is_active],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $product;
        });
    }
}
