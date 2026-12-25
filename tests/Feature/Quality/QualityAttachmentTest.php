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

namespace Tests\Feature\Quality;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Inspection;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\QualityStandard;
use App\Models\Unit;
use App\Models\User;
use App\Support\Controls\AttachmentException;
use App\Support\Controls\AttachmentService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QualityAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Inspection $inspection;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Aarav Mills', 'code' => 'ARM']);
        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $product = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'C40', 'name' => 'Combed 40s']);
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $standard = QualityStandard::create([
            'company_id' => $this->company->id,
            'code' => 'QS-ATT',
            'name' => 'Moisture standard',
            'applies_to' => QualityStandard::APPLIES_ALL,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'is_active' => true,
        ]);

        $this->inspection = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000001',
            'quality_standard_id' => $standard->id,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'product_id' => $product->id,
            'inspected_quantity' => 10,
            'unit_id' => $kg->id,
            'status' => Inspection::STATUS_DRAFT,
            'result' => Inspection::RESULT_PENDING,
        ]);
    }

    private function userWithRole(string $role, ?Company $company = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => ($company ?? $this->company)->id])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_operator_can_attach_preview_download_and_soft_detach_on_inspection(): void
    {
        $operator = $this->userWithRole('operator');
        $file = UploadedFile::fake()->create('lab-moisture.pdf', 64, 'application/pdf');

        $this->actingAs($operator)->post('/quality/attachments', [
            'attachable_type' => 'inspection',
            'attachable_id' => $this->inspection->id,
            'file' => $file,
            'category' => Attachment::CATEGORY_TEST_CERTIFICATE,
            'caption' => 'Lab oven moisture report',
        ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $attachment = Attachment::firstOrFail();
        $this->assertSame('lab-moisture.pdf', $attachment->original_name);
        $this->assertSame(Attachment::CATEGORY_TEST_CERTIFICATE, $attachment->category);
        $this->assertSame($operator->id, $attachment->uploaded_by);
        Storage::disk('local')->assertExists($attachment->path);

        // Inspection page renders the attached file + drag-and-drop card
        $this->actingAs($operator)->get("/quality/inspections/{$this->inspection->id}")
            ->assertOk()
            ->assertSee('lab-moisture.pdf')
            ->assertSee('Lab oven moisture report')
            ->assertSee('Drop a file here or click to attach');

        // Viewer can download + preview
        $viewer = $this->userWithRole('viewer');
        $this->actingAs($viewer)->get("/quality/attachments/{$attachment->id}/download")
            ->assertOk();
        $this->actingAs($viewer)->get("/quality/attachments/{$attachment->id}/download?preview=1")
            ->assertOk();

        // Viewer cannot upload or detach
        $this->actingAs($viewer)->delete("/quality/attachments/{$attachment->id}")
            ->assertForbidden();

        // Operator can soft-detach; audit log records both attach and detach
        $this->actingAs($operator)->delete("/quality/attachments/{$attachment->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(Attachment::find($attachment->id));
        $this->assertNotNull(Attachment::withTrashed()->find($attachment->id));
        $this->assertSame(2, AuditLog::where('auditable_type', 'attachment')->count());
    }

    public function test_unsupported_mime_type_is_rejected_by_validation_and_service(): void
    {
        $operator = $this->userWithRole('operator');
        $exe = UploadedFile::fake()->create('script.php', 12, 'application/x-php');

        $this->actingAs($operator)->post('/quality/attachments', [
            'attachable_type' => 'inspection',
            'attachable_id' => $this->inspection->id,
            'file' => $exe,
        ])
            ->assertRedirect()
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Attachment::count());

        $this->expectException(AttachmentException::class);
        app(AttachmentService::class)->attach($this->inspection, $exe, $operator);
    }

    public function test_attachments_are_isolated_per_company(): void
    {
        $foreign = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $foreignUser = $this->userWithRole('admin', $foreign);
        $localAdmin = $this->userWithRole('admin');

        $attachment = app(AttachmentService::class)->attach(
            $this->inspection,
            UploadedFile::fake()->create('defect.png', 32, 'image/png'),
            $localAdmin,
            Attachment::CATEGORY_DEFECT_PHOTO,
        );

        $this->actingAs($foreignUser)->post('/quality/attachments', [
            'attachable_type' => 'inspection',
            'attachable_id' => $this->inspection->id,
            'file' => UploadedFile::fake()->create('intrude.pdf', 10, 'application/pdf'),
        ])->assertForbidden();

        $this->actingAs($foreignUser)->get("/quality/attachments/{$attachment->id}/download")->assertForbidden();
        $this->actingAs($foreignUser)->delete("/quality/attachments/{$attachment->id}")->assertForbidden();
        $this->assertNotNull(Attachment::find($attachment->id));
    }
}
