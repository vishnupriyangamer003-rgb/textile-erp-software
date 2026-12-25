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

namespace Tests\Feature\Masters;

use App\Models\AttributeOption;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Section;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * End-to-end seeder idempotency (TESTPLAN §6, PLAN Phase 2 task 2.7).
 */
class MasterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_when_run_twice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $firstSnapshot = $this->counts();

        $this->seed(DatabaseSeeder::class);
        $secondSnapshot = $this->counts();

        $this->assertSame($firstSnapshot, $secondSnapshot, 'running db:seed twice must not create duplicate rows');
        $this->assertGreaterThan(0, $firstSnapshot['product_types']);
        $this->assertGreaterThan(0, $firstSnapshot['categories']);
        $this->assertGreaterThan(0, $firstSnapshot['attributes']);
        $this->assertGreaterThan(0, $firstSnapshot['products']);
        $this->assertGreaterThan(0, $firstSnapshot['variants']);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return [
            'permissions' => Permission::count(),
            'roles' => Role::count(),
            'companies' => Company::count(),
            'branches' => Branch::count(),
            'departments' => Department::count(),
            'sections' => Section::count(),
            'suppliers' => Supplier::count(),
            'customers' => Customer::count(),
            'product_types' => ProductType::count(),
            'categories' => Category::count(),
            'attributes' => ProductAttribute::count(),
            'options' => AttributeOption::count(),
            'products' => Product::count(),
            'attribute_values' => ProductAttributeValue::count(),
            'variants' => ProductVariant::count(),
            'users' => User::count(),
        ];
    }
}
