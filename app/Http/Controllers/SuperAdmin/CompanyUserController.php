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

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdmin\Concerns\RedirectsToStudioTab;
use App\Http\Requests\SuperAdmin\CompanyUserPasswordRequest;
use App\Http\Requests\SuperAdmin\CompanyUserRequest;
use App\Http\Requests\SuperAdmin\CompanyUserRoleRequest;
use App\Models\Company;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Super-Admin "Company Logins & Access" centre (PLAN Phase 25).
 *
 * Every write funnels through CompanyUserControlService (one transaction +
 * one `control_area = 'login'` audit row + a required reason), so this
 * controller only validates, catches SuperAdminException and redirects.
 */
class CompanyUserController extends Controller
{
    use RedirectsToStudioTab;

    public function __construct(
        private readonly CompanyUserControlService $service,
    ) {}

    public function index(Company $company): View
    {
        $users = User::query()
            ->where('company_id', $company->id)
            ->with('roles')
            ->orderBy('name')
            ->get();

        // x_user_controls has no relation on User (R1: User.php untouched) —
        // one keyed query instead of N+1 lazy loads.
        $controls = XUserControl::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->keyBy('user_id');

        return view('superadmin.users', [
            'company' => $company,
            'users' => $users,
            'controls' => $controls,
            'roles' => CompanyUserControlService::ASSIGNABLE_ROLES,
            'summary' => $this->service->summary($company),
            'tempPassword' => Str::password(18),
        ]);
    }

    public function store(CompanyUserRequest $request, Company $company): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $user = $this->service->create(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['email' => $e->getMessage()])
                ->withInput($request->except('password'));
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "Login created for {$user->name}.")
            ->with('temp_password', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => $validated['password'],
            ]);
    }

    public function update(CompanyUserRequest $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->service->update(
                $company,
                $user,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['email' => $e->getMessage()])
                ->withInput();
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "Details updated for {$user->name}.");
    }

    /**
     * The generated password is returned to THIS screen once and never stored
     * in an audit row (Phase 25.4).
     */
    public function resetPassword(CompanyUserPasswordRequest $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $plain = $this->service->resetPassword(
                $company,
                $user,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['reason' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "Password reset for {$user->name} — share it once; they must change it at next sign-in.")
            ->with('temp_password', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => $plain,
            ]);
    }

    public function updateRole(CompanyUserRoleRequest $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->service->updateRole(
                $company,
                $user,
                $validated['role'],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['role' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "{$user->name} is now {$validated['role']}.");
    }

    public function block(Request $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->block($company, $user, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['reason' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "{$user->name} is blocked — they cannot sign in, and any live session was ended.");
    }

    public function unblock(Request $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->unblock($company, $user, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['reason' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', "{$user->name} can sign in again.");
    }

    public function revokeSessions(Request $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $deleted = $this->service->revokeSessions($company, $user, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['reason' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', $deleted === 0
                ? "{$user->name} had no open session — nothing to revoke."
                : "{$deleted} open session(s) for {$user->name} were ended — they will be asked to sign in again.");
    }

    public function forceChange(Request $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'value' => ['sometimes', 'boolean'],
        ]);

        $force = $request->boolean('value', true);

        try {
            $this->service->setForceChange($company, $user, $force, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return $this->studioOrRoute($request, $company, 'superadmin.users.index')
                ->withErrors(['reason' => $e->getMessage()]);
        }

        return $this->studioOrRoute($request, $company, 'superadmin.users.index')
            ->with('success', $force
                ? "{$user->name} must change their password at next sign-in."
                : "{$user->name} is no longer required to change their password.");
    }
}
