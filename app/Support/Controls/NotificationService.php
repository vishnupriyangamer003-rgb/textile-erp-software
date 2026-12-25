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

use App\Models\ErpNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * In-app notifications for approvals, low-stock alerts, quality holds, and
 * finished exports (PLAN Phase 11, M12).
 */
class NotificationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(
        int $companyId,
        int $userId,
        string $type,
        string $title,
        ?string $body = null,
        ?string $actionUrl = null,
        array $data = [],
    ): ErpNotification {
        return ErpNotification::create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'action_url' => $actionUrl,
            'data' => $data === [] ? null : $data,
        ]);
    }

    /**
     * Notify every active user in `$companyId` who holds `$permission`.
     */
    public function notifyPermission(
        int $companyId,
        string $permission,
        string $type,
        string $title,
        ?string $body = null,
        ?string $actionUrl = null,
        array $data = [],
    ): int {
        $users = User::query()
            ->where(function ($query) use ($companyId) {
                $query->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->get()
            ->filter(fn (User $user) => $user->can($permission));

        $count = 0;

        DB::transaction(function () use ($users, $companyId, $type, $title, $body, $actionUrl, $data, &$count): void {
            foreach ($users as $user) {
                $this->notify($companyId, $user->id, $type, $title, $body, $actionUrl, $data);
                $count++;
            }
        });

        return $count;
    }

    /**
     * @throws ControlsException
     */
    public function markRead(ErpNotification $notification, User $actor): void
    {
        if ((int) $notification->user_id !== (int) $actor->id) {
            throw new ControlsException('You can only mark your own notifications as read.');
        }

        $notification->markAsRead();
    }

    public function markAllRead(int $companyId, User $actor): int
    {
        return ErpNotification::query()
            ->where('company_id', $companyId)
            ->where('user_id', $actor->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
