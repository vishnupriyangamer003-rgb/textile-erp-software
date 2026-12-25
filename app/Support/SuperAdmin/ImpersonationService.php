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

namespace App\Support\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XImpersonation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Single transactional writer for Super-Admin "Login As" (PLAN Phase 27.2-27.4).
 *
 * Mirrors {@see CompanyUserControlService}: a required non-empty `reason`, ONE
 * `DB::transaction`, ONE immutable `XControlAudit` row per state change
 * (`control_area = 'impersonation'`), and the identity swap itself kept OUTSIDE
 * the transaction so a failed write can never leave a half-switched session.
 *
 * Safety rails (Phase 27.3) all live in `assertRails()` and run before
 * anything is written: never a `super-admin`, never across companies, never
 * into a `suspended` company, never a blocked login.
 *
 * The "at most one open row per session" rule is enforced here rather than by
 * a partial unique index, because MySQL ignores `WHERE` on unique indexes and
 * SQLite supports it — the schema would otherwise mean different things on
 * the two engines. `closeOpenRows()` runs first on every start.
 */
class ImpersonationService
{
    public const CONTROL_AREA = 'impersonation';

    /** Session key holding the whole snapshot (row, actor, target, company). */
    public const SESSION_KEY = 'erp_impersonation';

    /** Session key holding the previous active company, restored on leave. */
    public const SESSION_PREVIOUS_COMPANY = 'erp_impersonation_previous_company';

    /** Default audit reason for the one-click "leave" button. */
    public const LEAVE_REASON = 'Returned to the Super-Admin console';

    public const LOGOUT_REASON = 'Signed out while logged in as this login';

    public const REPLACED_REASON = 'Superseded by a newer Login As visit';

    /**
     * Open a visit: validate the rails, close anything left open, write the
     * row + its audit, then swap the session identity to the target.
     *
     * @param  string  $reason  required, goes on the audit row
     */
    public function start(
        Company $company,
        User $target,
        User $actor,
        string $reason,
        ?string $ip = null,
        ?string $userAgent = null,
    ): XImpersonation {
        $this->assertRails($company, $target);
        $reason = $this->requireReason($reason);

        $role = (string) ($target->getRoleNames()->first() ?? 'user');

        $row = DB::transaction(function () use ($company, $target, $actor, $reason, $ip, $userAgent, $role): XImpersonation {
            $this->closeOpenRows($actor->id, self::REPLACED_REASON, $ip);

            $row = XImpersonation::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'impersonated_user_id' => $target->id,
                'started_at' => now(),
                'ended_at' => null,
                'end_reason' => null,
                'ip_address' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            ]);

            $this->recordAudit($company->id, $actor->id, 'impersonation.started', null, [
                'impersonated_user_id' => $target->id,
                'impersonated_user' => $target->name,
                'impersonated_email' => $target->email,
                'role' => $role,
                'started_at' => $row->started_at?->toDateTimeString(),
                'ended_at' => null,
            ], $reason, $ip);

            return $row;
        });

        $this->openSession($row, $target, $actor, $company, $role);

        return $row;
    }

    /**
     * Close the visit, write the closing audit and restore the real identity.
     * Returns the actor so the caller can redirect them home; null means the
     * session was not impersonating (a no-op, never an error).
     */
    public function leave(Request $request, ?string $reason = null): ?User
    {
        $context = $this->context($request);

        if ($context === null) {
            return null;
        }

        $reason = $this->requireReason($reason ?? self::LEAVE_REASON);
        $actor = User::query()->find((int) ($context['actor_id'] ?? 0));

        $this->closeRow((int) ($context['row_id'] ?? 0), $reason, $request->ip(), $actor?->id);

        $this->closeSession($request);

        // Restore the real Super-Admin and the company scope they had open.
        if ($actor !== null) {
            Auth::login($actor);
        }

        $previous = $request->session()->get(self::SESSION_PREVIOUS_COMPANY);
        if ($previous) {
            $request->session()->put('current_company_id', $previous);
        } else {
            $request->session()->forget('current_company_id');
        }

        return $actor;
    }

    /**
     * Called from the Logout event: a sign-out must never leave an open row
     * behind (PLAN 27.3 "auto-ends on logout").
     */
    public function closeOnLogout(Request $request): ?XImpersonation
    {
        $context = $this->context($request);

        if ($context === null) {
            return null;
        }

        $row = $this->closeRow(
            (int) ($context['row_id'] ?? 0),
            self::LOGOUT_REASON,
            $request->ip(),
            (int) ($context['actor_id'] ?? 0),
        );

        $this->closeSession($request);

        return $row;
    }

    /** @return array<string, mixed>|null */
    public function context(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $context = $request->session()->get(self::SESSION_KEY);

        return is_array($context) ? $context : null;
    }

    public function isImpersonating(Request $request): bool
    {
        return $this->context($request) !== null;
    }

    /**
     * The non-negotiable rails (PLAN 27.3). A cross-company target is an
     * `abort(403)` — the id simply does not belong to that screen; the other
     * rails are refusals with a plain-English reason so the operator
     * understands what to fix.
     */
    private function assertRails(Company $company, User $target): void
    {
        abort_unless($target->company_id === $company->id, 403, 'That login belongs to a different company.');

        if ($target->hasRole('super-admin')) {
            throw new SuperAdminException(
                'You are already a Super-Admin — Login As is for opening a company login, not another Super-Admin.',
            );
        }

        $status = app(SuperAdminControlResolver::class)->operationalStatus($company->id);
        if ($status === XBusinessProfile::STATUS_SUSPENDED) {
            throw new SuperAdminException(
                "{$company->name} is suspended by the platform administrator, so its logins cannot be opened.",
            );
        }

        if (! (bool) $target->is_active) {
            throw new SuperAdminException(
                "This login is blocked, so it cannot be opened. Unblock {$target->name} first.",
            );
        }
    }

    /**
     * Close every open row for this actor so a session can never hold two
     * live visits (documented invariant: one open row per session).
     *
     * @return int how many rows were closed
     */
    private function closeOpenRows(int $actorId, string $reason, ?string $ip): int
    {
        $open = XImpersonation::query()
            ->where('actor_id', $actorId)
            ->whereNull('ended_at')
            ->get();

        foreach ($open as $row) {
            $this->stampClosed($row, $reason, $ip, $actorId);
        }

        return $open->count();
    }

    private function closeRow(int $rowId, string $reason, ?string $ip, ?int $actorId): ?XImpersonation
    {
        $row = $rowId > 0 ? XImpersonation::query()->find($rowId) : null;

        if ($row === null || ! $row->isActive()) {
            return null;
        }

        return $this->stampClosed($row, $reason, $ip, $actorId ?? (int) $row->actor_id);
    }

    private function stampClosed(XImpersonation $row, string $reason, ?string $ip, int $actorId): XImpersonation
    {
        return DB::transaction(function () use ($row, $reason, $ip, $actorId): XImpersonation {
            $row->ended_at = now();
            $row->end_reason = $reason;
            $row->save();

            $this->recordAudit((int) $row->company_id, $actorId, 'impersonation.ended', [
                'started_at' => $row->started_at?->toDateTimeString(),
                'ended_at' => null,
            ], [
                'impersonated_user_id' => (int) $row->impersonated_user_id,
                'started_at' => $row->started_at?->toDateTimeString(),
                'ended_at' => $row->ended_at?->toDateTimeString(),
                'end_reason' => $reason,
            ], $reason, $ip);

            return $row;
        });
    }

    /**
     * Remember who we really are and switch identity. Kept out of the
     * transaction above so a failed write can never half-switch a session.
     */
    private function openSession(XImpersonation $row, User $target, User $actor, Company $company, string $role): void
    {
        $session = request()->session();

        // Remember the scope the Super-Admin was browsing so leave can put it back.
        $previous = $session->get('current_company_id');
        if ($previous) {
            $session->put(self::SESSION_PREVIOUS_COMPANY, $previous);
        }

        $session->put(self::SESSION_KEY, [
            'row_id' => (int) $row->id,
            'actor_id' => (int) $actor->id,
            'actor_name' => $actor->name,
            'target_id' => (int) $target->id,
            'target_name' => $target->name,
            'target_email' => $target->email,
            'role' => $role,
            'company_id' => (int) $company->id,
            'company_name' => $company->name,
            'started_at' => $row->started_at?->toDateTimeString(),
        ]);

        // The visit happens in the TARGET's company scope from here on.
        $session->put('current_company_id', $company->id);

        // A brand-new internal login has never verified its address; the
        // platform administrator opening it is the vouch, otherwise every
        // visit would bounce to the "verify your e-mail" screen.
        if ($target->email_verified_at === null) {
            $target->email_verified_at = now();
            $target->save();
        }

        Auth::login($target);
    }

    private function closeSession(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::SESSION_PREVIOUS_COMPANY]);
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required for a Login As visit.');
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(
        int $companyId,
        int $actorId,
        string $action,
        ?array $before,
        array $after,
        string $reason,
        ?string $ip,
    ): void {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => self::CONTROL_AREA,
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
