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

namespace Tests\Feature\Controls;

use App\Jobs\ExportReportJob;
use App\Models\ApprovalRequest;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Models\ErpNotification;
use App\Models\ExportJob;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Controls\ApprovalService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ControlsAndReportsUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $manager;

    private User $operator;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->company = Company::create(['name' => 'Aarav Mills', 'code' => 'ARM']);

        $this->manager = User::factory()->create(['company_id' => $this->company->id]);
        $this->manager->assignRole('manager');

        $this->operator = User::factory()->create(['company_id' => $this->company->id]);
        $this->operator->assignRole('operator');

        $this->viewer = User::factory()->create(['company_id' => $this->company->id]);
        $this->viewer->assignRole('viewer');
    }

    public function test_approvals_queue_and_notifications_work_over_http(): void
    {
        $supplier = Supplier::create(['company_id' => $this->company->id, 'code' => 'S1', 'name' => 'Yarn Co']);
        $po = PurchaseOrder::create([
            'company_id' => $this->company->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-09',
            'status' => PurchaseOrder::STATUS_SUBMITTED,
        ]);

        $approval = app(ApprovalService::class)->submit($po, 'purchase', 'Approve PO-000001', $this->operator);

        // Viewer can view approvals queue, cannot approve
        $this->actingAs($this->viewer)->get('/approvals')->assertOk()->assertSee('APR-000001');
        $this->actingAs($this->operator)->post("/approvals/{$approval->id}/approve")->assertForbidden();

        // Manager approves -> requester receives notification and can mark read
        $this->actingAs($this->manager)->post("/approvals/{$approval->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $approval->fresh()->status);

        $notif = ErpNotification::where('user_id', $this->operator->id)->firstOrFail();
        $this->actingAs($this->operator)->get('/dashboard')->assertOk()->assertSee('erpNotificationCenter', false);
        $this->actingAs($this->operator)->getJson('/notifications?format=json')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonFragment(['id' => $notif->id]);
        $this->actingAs($this->operator)->get('/notifications')->assertOk()->assertSee('Approve PO-000001');
        $this->actingAs($this->operator)->postJson("/notifications/{$notif->id}/read")
            ->assertOk()
            ->assertJson(['ok' => true]);
        $this->assertNotNull($notif->fresh()->read_at);
        $this->actingAs($this->operator)->postJson('/notifications/read-all')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_audit_log_roles_sequences_and_attachment_restore_screens(): void
    {
        $admin = User::factory()->create(['company_id' => $this->company->id]);
        $admin->assignRole('admin');

        $seq = DocumentSequence::create([
            'company_id' => $this->company->id,
            'document_type' => 'sales_order',
            'prefix' => 'SO-',
            'next_number' => 5,
            'padding' => 6,
            'is_active' => true,
        ]);

        $att = Attachment::create([
            'company_id' => $this->company->id,
            'attachable_type' => 'purchase_order',
            'attachable_id' => 1,
            'disk' => 'local',
            'path' => 'attachments/test.pdf',
            'original_name' => 'spec-sheet.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 512,
        ]);
        $att->delete();

        $this->actingAs($admin)->get('/audit')->assertOk()->assertSee('document_sequence');
        $this->actingAs($admin)->get('/settings/roles')->assertOk()->assertSee('spec-sheet.pdf')->assertSee('sales_order');

        $this->actingAs($admin)->put("/settings/sequences/{$seq->id}", [
            'prefix' => 'ORD-',
            'next_number' => 10,
            'padding' => 5,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame('ORD-', $seq->fresh()->prefix);
        $this->assertSame(10, $seq->fresh()->next_number);

        $this->actingAs($admin)->post("/settings/attachments/{$att->id}/restore")->assertRedirect();
        $this->assertNull($att->fresh()->deleted_at);
    }

    public function test_reports_dashboards_and_queued_export_download_over_http(): void
    {
        Storage::fake('local');
        Queue::fake();

        $this->seed(DatabaseSeeder::class);
        $company = Company::query()->firstOrFail();
        $viewer = User::factory()->create(['company_id' => $company->id]);
        $viewer->assignRole('viewer');

        $this->actingAs($viewer)->get('/reports')
            ->assertOk()
            ->assertSee('1. Inventory KPI')
            ->assertSee('Stock Balance by Address');

        $this->actingAs($viewer)->get('/reports/stock_balance')
            ->assertOk()
            ->assertSee('POP1');

        $this->actingAs($viewer)->post('/reports/stock_balance/export', ['format' => 'csv'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $job = ExportJob::firstOrFail();
        app()->call([new ExportReportJob($job->id), 'handle']);

        $this->actingAs($viewer)->get("/reports/exports/{$job->id}/download")
            ->assertOk();
    }
}
