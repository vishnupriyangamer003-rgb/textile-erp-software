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

namespace App\Support\Controls;

use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Centralized approval queue service (PLAN Phase 11, M12).
 *
 * Enforces:
 * - State machine (`pending` -> `approved` | `rejected` | `cancelled`; never twice).
 * - Server-side `approvals.approve` permission check + company isolation.
 * - Mandatory decision reason when rejecting.
 * - Notification dispatch to approvers on submit and requester on decision.
 */
class ApprovalService
{
    public function __construct(
        private readonly DocumentSequenceService $sequences,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Submit an entity for manager approval.
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws ControlsException
     */
    public function submit(
        Model $target,
        string $module,
        string $title,
        User $actor,
        ?string $summary = null,
        array $metadata = [],
    ): ApprovalRequest {
        $companyId = (int) $target->getAttribute('company_id');

        if ($companyId <= 0) {
            throw new ControlsException('Target record has no company scope for approval.');
        }

        $morphKey = $target->getMorphClass();

        return DB::transaction(function () use ($target, $companyId, $morphKey, $module, $title, $actor, $summary, $metadata): ApprovalRequest {
            $alreadyPending = ApprovalRequest::query()
                ->where('company_id', $companyId)
                ->where('approvable_type', $morphKey)
                ->where('approvable_id', $target->getKey())
                ->where('status', ApprovalRequest::STATUS_PENDING)
                ->exists();

            if ($alreadyPending) {
                throw new ControlsException('An approval request is already pending for this record.');
            }

            $number = $this->sequences->nextNumber($companyId, 'approval_request', 'APR-');

            $approval = ApprovalRequest::create([
                'company_id' => $companyId,
                'branch_id' => $target->getAttribute('branch_id'),
                'request_number' => $number,
                'module' => trim($module),
                'approvable_type' => $morphKey,
                'approvable_id' => $target->getKey(),
                'title' => trim($title),
                'summary' => $summary !== null && trim($summary) !== '' ? trim($summary) : null,
                'status' => ApprovalRequest::STATUS_PENDING,
                'requested_by' => $actor->id,
                'requested_at' => now(),
                'metadata' => $metadata === [] ? null : $metadata,
            ]);

            $this->notifications->notifyPermission(
                $companyId,
                'approvals.approve',
                'approval_pending',
                "Approval needed: {$approval->title}",
                "{$approval->request_number} submitted by {$actor->name}.",
                Route::has('approvals.index') ? route('approvals.index') : null,
                ['approval_request_id' => $approval->id],
            );

            return $approval;
        });
    }

    /**
     * @throws ControlsException
     */
    public function approve(ApprovalRequest $approval, User $actor, ?string $reason = null): ApprovalRequest
    {
        return $this->decide($approval, ApprovalRequest::STATUS_APPROVED, $actor, $reason);
    }

    /**
     * @throws ControlsException
     */
    public function reject(ApprovalRequest $approval, User $actor, string $reason): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw new ControlsException('A rejection reason is required.');
        }

        return $this->decide($approval, ApprovalRequest::STATUS_REJECTED, $actor, $reason);
    }

    /**
     * @throws ControlsException
     */
    public function cancel(ApprovalRequest $approval, User $actor, ?string $reason = null): ApprovalRequest
    {
        return DB::transaction(function () use ($approval, $actor, $reason): ApprovalRequest {
            $locked = ApprovalRequest::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw new ControlsException("Approval {$locked->request_number} is already {$locked->status}.");
            }

            if ((int) $locked->requested_by !== (int) $actor->id && ! $actor->can('approvals.approve')) {
                throw new ControlsException('Only the requester or an approver may cancel this request.');
            }

            $locked->forceFill([
                'status' => ApprovalRequest::STATUS_CANCELLED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : 'Cancelled',
            ])->save();

            return $locked->fresh(['requester', 'decider']);
        });
    }

    /**
     * @throws ControlsException
     */
    private function decide(ApprovalRequest $approval, string $status, User $actor, ?string $reason): ApprovalRequest
    {
        if (! $actor->can('approvals.approve')) {
            throw new ControlsException('You do not have permission (approvals.approve) to decide approvals.');
        }

        if ($actor->company_id !== null && (int) $actor->company_id !== (int) $approval->company_id) {
            throw new ControlsException('Cannot decide an approval belonging to another company.');
        }

        return DB::transaction(function () use ($approval, $status, $actor, $reason): ApprovalRequest {
            $locked = ApprovalRequest::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw new ControlsException("Approval {$locked->request_number} is already {$locked->status}.");
            }

            $locked->forceFill([
                'status' => $status,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            ])->save();

            $this->notifications->notify(
                (int) $locked->company_id,
                (int) $locked->requested_by,
                'approval_decided',
                "Approval {$status}: {$locked->title}",
                "{$locked->request_number} was {$status} by {$actor->name}.",
                Route::has('approvals.index') ? route('approvals.index') : null,
                ['approval_request_id' => $locked->id, 'status' => $status],
            );

            return $locked->fresh(['requester', 'decider']);
        });
    }
}
