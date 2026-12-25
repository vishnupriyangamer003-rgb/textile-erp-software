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

namespace Database\Seeders;

use App\Models\AttributeOption;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Support\Masters\VariantEngine;
use Illuminate\Database\Seeder;

/**
 * Demo dynamic masters (PLAN Phase 2 task 2.6).
 *
 * Seeds textile product types, multi-level category trees, all 8 attribute
 * data types (including variant axes with explicit SKU codes and filterable
 * attributes), sample products with typed values, and generated variants for
 * every active company. Idempotent via updateOrCreate + VariantEngine::sync().
 */
class MasterSeeder extends Seeder
{
    public function run(): void
    {
        $engine = app(VariantEngine::class);

        Company::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->each(fn (Company $company) => $this->seedCompany($company, $engine));
    }

    private function seedCompany(Company $company, VariantEngine $engine): void
    {
        $fabric = ProductType::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'FAB'],
            ['name' => 'Fabric', 'description' => 'Woven, knitted and grey fabrics', 'is_active' => true],
        );

        $yarn = ProductType::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'YRN'],
            ['name' => 'Yarn', 'description' => 'Spun and filament yarns for weaving and knitting', 'is_active' => true],
        );

        $garment = ProductType::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'GAR'],
            ['name' => 'Garment', 'description' => 'Finished apparel items', 'is_active' => true],
        );

        // Category trees
        $woven = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'WVN'],
            ['product_type_id' => $fabric->id, 'parent_id' => null, 'name' => 'Woven Fabrics', 'is_active' => true],
        );
        $poplinCat = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'POP'],
            ['product_type_id' => $fabric->id, 'parent_id' => $woven->id, 'name' => 'Poplin & Shirting', 'is_active' => true],
        );

        $fibre = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'FIB'],
            ['product_type_id' => $yarn->id, 'parent_id' => null, 'name' => 'Fibre', 'is_active' => true],
        );
        $cotton = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'COT'],
            ['product_type_id' => $yarn->id, 'parent_id' => $fibre->id, 'name' => 'Cotton', 'is_active' => true],
        );
        $combed = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'COTC'],
            ['product_type_id' => $yarn->id, 'parent_id' => $cotton->id, 'name' => 'Combed', 'is_active' => true],
        );

        $apparel = Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'APP'],
            ['product_type_id' => $garment->id, 'parent_id' => null, 'name' => 'Apparel', 'is_active' => true],
        );
        Category::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'SHR'],
            ['product_type_id' => $garment->id, 'parent_id' => $apparel->id, 'name' => 'Shirts', 'is_active' => true],
        );

        // Typed attributes (all 8 types) + variant axes
        $colour = $this->upsertAttribute($company, 'COLOUR', [
            'name' => 'Colour',
            'data_type' => 'dropdown',
            'is_variant' => true,
            'is_filterable' => true,
        ], [
            ['value' => 'Red', 'code' => 'R'],
            ['value' => 'Dark Blue', 'code' => 'DB'],
            ['value' => 'White', 'code' => 'W'],
        ]);

        $size = $this->upsertAttribute($company, 'SIZE', [
            'name' => 'Size',
            'data_type' => 'dropdown',
            'is_variant' => true,
            'is_filterable' => true,
        ], [
            ['value' => 'Small', 'code' => 'S'],
            ['value' => 'Medium', 'code' => 'M'],
            ['value' => 'Large', 'code' => 'L'],
        ]);

        $gsm = $this->upsertAttribute($company, 'GSM', [
            'name' => 'Fabric GSM',
            'data_type' => 'measurement',
            'unit_hint' => 'g/m²',
            'is_filterable' => true,
        ]);

        $width = $this->upsertAttribute($company, 'WIDTH', [
            'name' => 'Width',
            'data_type' => 'decimal',
            'unit_hint' => 'cm',
        ]);

        $ends = $this->upsertAttribute($company, 'ENDS', [
            'name' => 'Thread count',
            'data_type' => 'number',
            'unit_hint' => 'EPI',
        ]);

        $finish = $this->upsertAttribute($company, 'FINISH', [
            'name' => 'Finish treatments',
            'data_type' => 'multiselect',
        ], [
            ['value' => 'Mercerized', 'code' => 'MR'],
            ['value' => 'Sanforized', 'code' => 'SF'],
            ['value' => 'Enzyme Washed', 'code' => 'EW'],
        ]);

        $washable = $this->upsertAttribute($company, 'WASHABLE', [
            'name' => 'Machine washable',
            'data_type' => 'bool',
            'is_filterable' => true,
        ]);

        $launched = $this->upsertAttribute($company, 'LAUNCHED', [
            'name' => 'Launch date',
            'data_type' => 'date',
        ]);

        $notes = $this->upsertAttribute($company, 'SPEC_NOTE', [
            'name' => 'Specification note',
            'data_type' => 'text',
        ]);

        // Demo products + attribute values + synced variants
        $poplin = Product::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'POP1'],
            [
                'product_type_id' => $fabric->id,
                'category_id' => $poplinCat->id,
                'name' => 'Cotton Poplin 40s',
                'barcode' => '8901000001011',
                'description' => 'Combed 40s cotton poplin for shirting',
                'is_active' => true,
            ],
        );

        $this->setValue($poplin, $colour, 'Dark Blue');
        $this->setValue($poplin, $size, 'Medium');
        $this->setValue($poplin, $gsm, '135', 135.0);
        $this->setValue($poplin, $width, '114.5', 114.5);
        $this->setValue($poplin, $ends, '120', 120.0);
        $this->setValue($poplin, $finish, '["Mercerized","Sanforized"]');
        $this->setValue($poplin, $washable, '1');
        $this->setValue($poplin, $launched, '2026-11-01');
        $this->setValue($poplin, $notes, 'Reactive dyed batch standard');
        $engine->sync($poplin);

        $oxford = Product::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'OXF1'],
            [
                'product_type_id' => $fabric->id,
                'category_id' => $poplinCat->id,
                'name' => 'Oxford Shirting',
                'barcode' => '8901000001028',
                'description' => 'Basketweave cotton oxford fabric',
                'is_active' => true,
            ],
        );

        $this->setValue($oxford, $gsm, '165', 165.0);
        $this->setValue($oxford, $width, '148', 148.0);
        $this->setValue($oxford, $washable, '1');
        $engine->sync($oxford);

        Product::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'COM40'],
            [
                'product_type_id' => $yarn->id,
                'category_id' => $combed->id,
                'name' => '40s Combed Ring Spun Yarn',
                'barcode' => '8901000002018',
                'description' => 'Dormant yarn line kept for historical batches',
                'is_active' => false,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{value: string, code: string|null}>  $options
     */
    private function upsertAttribute(Company $company, string $code, array $attributes, array $options = []): ProductAttribute
    {
        $attribute = ProductAttribute::updateOrCreate(
            ['company_id' => $company->id, 'code' => $code],
            array_merge([
                'is_variant' => false,
                'is_required' => false,
                'is_filterable' => false,
                'is_active' => true,
            ], $attributes),
        );

        foreach ($options as $sortOrder => $option) {
            AttributeOption::updateOrCreate(
                ['product_attribute_id' => $attribute->id, 'value' => $option['value']],
                ['code' => $option['code'], 'sort_order' => $sortOrder],
            );
        }

        return $attribute;
    }

    private function setValue(Product $product, ProductAttribute $attribute, string $value, ?float $valueNum = null): void
    {
        ProductAttributeValue::updateOrCreate(
            ['product_id' => $product->id, 'product_attribute_id' => $attribute->id],
            [
                'company_id' => $product->company_id,
                'value' => $value,
                'value_num' => $valueNum,
            ],
        );
    }
}
