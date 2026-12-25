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

namespace App\Http\Controllers\Controls;

use App\Http\Controllers\Controller;
use App\Models\ErpNotification;
use App\Support\Controls\ControlsException;
use App\Support\Controls\NotificationService;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $term = trim((string) $request->query('q', ''));

        $notifications = $companyId === null
            ? collect()
            : ErpNotification::query()
                ->forCompany($companyId)
                ->where('user_id', $request->user()->id)
                ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                    ->where('title', 'like', '%'.$term.'%')
                    ->orWhere('body', 'like', '%'.$term.'%')))
                ->latest('id')
                ->paginate(25)
                ->withQueryString();

        return view('controls.notifications.index', [
            'notifications' => $notifications,
            'term' => $term,
        ]);
    }

    public function markRead(Request $request, ErpNotification $notification): RedirectResponse
    {
        try {
            app(NotificationService::class)->markRead($notification, $request->user());
        } catch (ControlsException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $companyId = app(CurrentCompany::class)->id();
        if ($companyId !== null) {
            app(NotificationService::class)->markAllRead($companyId, $request->user());
        }

        return back()->with('success', 'All notifications marked as read.');
    }
}
