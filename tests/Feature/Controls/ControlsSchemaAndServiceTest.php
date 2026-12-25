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

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Models\ErpNotification;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Controls\ApprovalService;
use App\Support\Controls\ControlsException;
use App\Support\Controls\DocumentSequenceService;
use App\Support\Controls\NotificationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlsSchemaAndServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Aarav Mills', 'code' => 'ARM']);
        $supplier = Supplier::create(['company_id' => $this->company->id, 'code' => 'SUP1', 'name' => 'Yarn Co']);
        ProductType::create(['company_id' => $this->company->id, 'code' => 'YRN', 'name' => 'Yarn']);

        $this->po = PurchaseOrder::create([
            'company_id' => $this->company->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-09',
            'status' => PurchaseOrder::STATUS_SUBMITTED,
        ]);
    }

    private function userWithRole(string $role, ?Company $company = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => ($company ?? $this->company)->id])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_document_sequence_allocates_monotonically_per_company(): void
    {
        $other = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $sequences = app(DocumentSequenceService::class);

        $this->assertSame('PO-000001', $sequences->nextNumber($this->company->id, 'purchase_order', 'PO-'));
        $this->assertSame('PO-000002', $sequences->nextNumber($this->company->id, 'purchase_order', 'PO-'));
        $this->assertSame('PO-000001', $sequences->nextNumber($other->id, 'purchase_order', 'PO-'));

        $seq = DocumentSequence::query()
            ->where('company_id', $this->company->id)
            ->where('document_type', 'purchase_order')
            ->sole();
        $this->assertSame(3, $seq->next_number);
    }

    public function test_approval_workflow_enforces_state_machine_permissions_and_notifications(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');
        $approvals = app(ApprovalService::class);

        $request = $approvals->submit($this->po, 'purchase', 'Approve PO-000001', $operator, 'Urgent yarn order');

        $this->assertSame('APR-000001', $request->request_number);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->status);
        $this->assertSame(1, AuditLog::where('auditable_type', 'approval_request')->count());

        // Manager (holds approvals.approve) received a notification
        $this->assertSame(1, ErpNotification::where('user_id', $manager->id)->unread()->count());

        // Duplicate pending submission for the same record is blocked
        try {
            $approvals->submit($this->po, 'purchase', 'Duplicate', $operator);
            $this->fail('Expected duplicate pending approval to throw.');
        } catch (ControlsException $e) {
            $this->assertStringContainsString('already pending', $e->getMessage());
        }

        // Operator cannot approve
        try {
            $approvals->approve($request, $operator);
            $this->fail('Expected operator approval to throw.');
        } catch (ControlsException $e) {
            $this->assertStringContainsString('approvals.approve', $e->getMessage());
        }

        // Rejection requires a reason
        try {
            $approvals->reject($request, $manager, '   ');
            $this->fail('Expected blank rejection reason to throw.');
        } catch (ControlsException $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }

        // Manager approves -> requester notified; second decision blocked
        $approved = $approvals->approve($request, $manager, 'Within budget');
        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $approved->status);
        $this->assertSame($manager->id, $approved->decided_by);
        $this->assertSame(1, ErpNotification::where('user_id', $operator->id)->unread()->count());

        $this->expectException(ControlsException::class);
        $approvals->reject($approved, $manager, 'Too late');
    }

    public function test_notifications_mark_read_is_user_scoped(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');
        $notifications = app(NotificationService::class);

        $notif = $notifications->notify($this->company->id, $operator->id, 'low_stock', 'Low COM40 stock');
        $this->assertSame(1, ErpNotification::where('user_id', $operator->id)->unread()->count());

        try {
            $notifications->markRead($notif, $manager);
            $this->fail('Expected cross-user markRead to throw.');
        } catch (ControlsException) {
            $this->assertSame(1, ErpNotification::where('user_id', $operator->id)->unread()->count());
        }

        $notifications->markRead($notif, $operator);
        $this->assertSame(0, ErpNotification::where('user_id', $operator->id)->unread()->count());
    }
}
