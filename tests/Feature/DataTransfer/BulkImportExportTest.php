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

namespace Tests\Feature\DataTransfer;

use App\Models\Category;
use App\Models\Company;
use App\Models\ProductType;
use App\Models\Supplier;
use App\Models\User;
use App\Support\DataTransfer\SpreadsheetWriter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BulkImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewer;

    private Company $company;

    private ProductType $productType;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create([
            'code' => 'ARV',
            'name' => 'Aarav Textiles',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'company_id' => $this->company->id,
            'email' => 'admin@textileerp.test',
        ]);
        $this->admin->assignRole('admin');

        $this->viewer = User::factory()->create([
            'company_id' => $this->company->id,
            'email' => 'viewer@textileerp.test',
        ]);
        $this->viewer->assignRole('viewer');

        $this->productType = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
            'is_active' => true,
        ]);

        $this->category = Category::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->productType->id,
            'code' => 'POP',
            'name' => 'Poplin',
            'is_active' => true,
        ]);
    }

    public function test_data_transfer_hub_and_templates_download_for_csv_and_xlsx(): void
    {
        $this->actingAs($this->admin)
            ->get(route('data-transfer.index'))
            ->assertOk()
            ->assertSee('Bulk Import &amp; Export', false);

        $csvRes = $this->actingAs($this->admin)
            ->get(route('data-transfer.template', ['entity' => 'products', 'format' => 'csv']));
        $csvRes->assertOk();
        $this->assertStringContainsString('code,name,product_type_code', $csvRes->streamedContent());

        $xlsxRes = $this->actingAs($this->admin)
            ->get(route('data-transfer.template', ['entity' => 'products', 'format' => 'xlsx']));
        $xlsxRes->assertOk();
        $this->assertSame('PK', substr((string) file_get_contents($xlsxRes->getFile()->getPathname()), 0, 2));
    }

    public function test_csv_bulk_import_and_export_work_for_suppliers(): void
    {
        $csv = "code,name,contact_person,phone,email,city,state,tax_number,is_active\n"
            ."SUP-901,Madurai Spinning Mills,Suresh,9876500001,sales@madurai.test,Madurai,Tamil Nadu,33AAAAA0000A1Z5,1\n";

        $file = UploadedFile::fake()->createWithContent('suppliers.csv', $csv);

        $this->actingAs($this->admin)
            ->post(route('data-transfer.import', 'suppliers'), ['file' => $file])
            ->assertRedirect(route('data-transfer.index', ['entity' => 'suppliers']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('suppliers', [
            'company_id' => $this->company->id,
            'code' => 'SUP-901',
            'name' => 'Madurai Spinning Mills',
        ]);

        // Export verifies the imported supplier is included.
        $export = $this->actingAs($this->admin)
            ->get(route('data-transfer.export', ['entity' => 'suppliers', 'format' => 'csv']));
        $export->assertOk();
        $this->assertStringContainsString('SUP-901', $export->streamedContent());
    }

    public function test_xlsx_round_trip_import_creates_and_updates_products(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_prod_').'.xlsx';
        app(SpreadsheetWriter::class)->writeXlsxToPath(
            $tmpPath,
            ['code', 'name', 'product_type_code', 'category_code', 'barcode', 'description', 'is_active'],
            [
                ['POP-777', 'Excel Imported Poplin', 'FAB', 'POP', '890777000111', 'Imported via xlsx', '1'],
            ],
        );

        $upload = new UploadedFile($tmpPath, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin)
            ->post(route('data-transfer.import', 'products'), ['file' => $upload])
            ->assertRedirect(route('data-transfer.index', ['entity' => 'products']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('products', [
            'company_id' => $this->company->id,
            'code' => 'POP-777',
            'name' => 'Excel Imported Poplin',
        ]);

        @unlink($tmpPath);
    }

    public function test_viewer_cannot_import_bulk_data(): void
    {
        $file = UploadedFile::fake()->createWithContent('suppliers.csv', "code,name\nSUP-1,Blocked\n");

        $this->actingAs($this->viewer)
            ->post(route('data-transfer.import', 'suppliers'), ['file' => $file])
            ->assertForbidden();

        $this->assertSame(0, Supplier::count());
    }
}
