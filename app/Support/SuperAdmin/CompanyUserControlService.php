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
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single transactional writer for the Super-Admin "Company Logins & Access"
 * centre (PLAN Phase 25.2).
 *
 * Mirrors {@see SuperAdminControlService}: every method validates a non-empty
 * `$reason`, runs in ONE `DB::transaction`, appends an immutable `XControlAudit`
 * row with `control_area = 'login'`, and returns/echoes only what the UI needs.
 *
 * Users are NOT resolver-cached (there is no `SuperAdminControlResolver::user()`),
 * so — unlike the company-level control writers — no resolver `forget()` is
 * required here. Documented so the next agent does not invent one.
 *
 * Passwords never enter this class' audit trail: `config/audit.php`'s redaction
 * covers `password`, and the reset/create after-states deliberately carry only
 * flags (`must_change_password`, `password_changed_at`).
 */
class CompanyUserControlService
{
    /** Roles a Super-Admin may grant. `super-admin` is never among them. */
    public const ASSIGNABLE_ROLES = ['viewer', 'operator', 'manager', 'admin'];

    public const CONTROL_AREA = 'login';

    /**
     * Head-line numbers for card "6. Company Logins & Access".
     *
     * @return array{total: int, active: int, blocked: int, never_signed_in: int, must_change: int, locked: int}
     */
    public function summary(Company $company): array
    {
        $base = User::query()->where('company_id', $company->id);

        $total = (clone $base)->count();
        $blocked = (clone $base)->where('is_active', false)->count();
        $locked = XUserControl::query()
            ->whereIn('user_id', (clone $base)->pluck('id'))
            ->where('locked_until', '>', now())
            ->count();

        return [
            'total' => $total,
            'active' => $total - $blocked,
            'blocked' => $blocked,
            'never_signed_in' => (clone $base)->whereNull('last_login_at')->count(),
            'must_change' => (clone $base)->where('must_change_password', true)->count(),
            'locked' => $locked,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  name, email, password, role, reason
     */
    public function create(Company $company, array $data, User $actor, string $reason, ?string $ip = null): User
    {
        $reason = $this->requireReason($reason);
        $role = $this->requireAssignableRole($data['role'] ?? '');
        $email = trim((string) ($data['email'] ?? ''));

        if ($email === '') {
            throw new SuperAdminException('An email address is required for a new login.');
        }

        $user = DB::transaction(function () use ($company, $data, $actor, $reason, $ip, $role, $email): User {
            if (User::query()->where('email', $email)->exists()) {
                throw new SuperAdminException("The email {$email} is already used by another login — open it instead of creating a second one.");
            }

            $user = new User;
            $user->name = trim((string) ($data['name'] ?? ''));
            $user->email = $email;
            $user->password = (string) ($data['password'] ?? '');
            $user->company_id = $company->id;
            $user->must_change_password = true;
            $user->is_active = true;
            $user->password_changed_at = null;
            $user->last_login_at = null;
            $user->save();

            $user->syncRoles([$role]);

            $this->recordAudit($company->id, $actor->id, 'user.created', null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $role,
                'is_active' => true,
                'must_change_password' => true,
            ], $reason, $ip);

            return $user;
        });

        // Phase 28.2 — advisory metering only (never gates the create).
        app(UsageMeterService::class)->increment($company->id, UsageMeterService::METRIC_USERS);

        return $user;
    }

    /**
     * Fix a typo in a name or email. Nothing else on the row is touched.
     *
     * @param  array<string, mixed>  $data  name, email, reason
     */
    public function update(Company $company, User $user, array $data, User $actor, string $reason, ?string $ip = null): User
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);
        $email = trim((string) ($data['email'] ?? ''));

        if ($email === '') {
            throw new SuperAdminException('An email address is required.');
        }

        return DB::transaction(function () use ($company, $user, $data, $actor, $reason, $ip, $email): User {
            $duplicate = User::query()
                ->where('email', $email)
                ->where('id', '!=', $user->id)
                ->exists();

            if ($duplicate) {
                throw new SuperAdminException("The email {$email} is already used by another login.");
            }

            $before = ['name' => $user->name, 'email' => $user->email];

            $user->name = trim((string) ($data['name'] ?? $user->name));
            $user->email = $email;
            $user->save();

            $this->recordAudit($company->id, $actor->id, 'user.updated', $before, [
                'name' => $user->name,
                'email' => $user->email,
            ], $reason, $ip);

            return $user;
        });
    }

    /**
     * Reset a lost password: a fresh random password is generated, stored
     * hashed, and returned ONCE so the UI can show it. It is never written to
     * an audit row.
     */
    public function resetPassword(Company $company, User $user, User $actor, string $reason, ?string $ip = null): string
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);
        $plain = Str::password(18);

        DB::transaction(function () use ($company, $user, $actor, $reason, $ip, $plain): void {
            $before = ['must_change_password' => (bool) $user->must_change_password];

            $user->password = $plain;
            $user->password_changed_at = now();
            $user->must_change_password = true;
            $user->save();

            $this->recordAudit($company->id, $actor->id, 'password.reset', $before, [
                'must_change_password' => true,
                'password_changed_at' => now()->toDateTimeString(),
                'password' => '(set — never recorded)',
            ], $reason, $ip);
        });

        return $plain;
    }

    /**
     * Change THE role. `super-admin` is refused with an explanatory message —
     * only the platform administrator on /superadmin may ever grant it
     * (same guard as StaffController::assignRole).
     */
    public function updateRole(Company $company, User $user, string $role, User $actor, string $reason, ?string $ip = null): void
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);
        $role = $this->requireAssignableRole($role);

        DB::transaction(function () use ($company, $user, $role, $actor, $reason, $ip): void {
            $before = $user->getRoleNames()->all();

            $user->syncRoles([$role]);

            $this->recordAudit($company->id, $actor->id, 'role.changed', ['roles' => $before], [
                'roles' => [$role],
            ], $reason, $ip);
        });
    }

    /**
     * Block a login: the switch the login path reads (`users.is_active`) plus
     * the why/who on `x_user_controls`. Any live session of that user is
     * dropped in the same transaction so the block is immediate, not at the
     * next sign-in.
     */
    public function block(Company $company, User $user, User $actor, string $reason, ?string $ip = null): void
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);

        if ($user->is($actor)) {
            throw new SuperAdminException('You cannot block your own login — ask another Super-Admin to do it.');
        }

        DB::transaction(function () use ($company, $user, $actor, $reason, $ip): void {
            $control = $this->controlRow($user);
            $control->blocked_reason = Str::limit($reason, 500, '');
            $control->blocked_at = now();
            $control->blocked_by = $actor->id;
            $control->updated_by = $actor->id;
            $control->save();

            $user->is_active = false;
            $user->save();

            $this->dropSessions($user);

            $this->recordAudit($company->id, $actor->id, 'login.blocked', ['is_active' => true], [
                'is_active' => false,
                'blocked_reason' => $control->blocked_reason,
                'blocked_at' => now()->toDateTimeString(),
            ], $reason, $ip);
        });
    }

    public function unblock(Company $company, User $user, User $actor, string $reason, ?string $ip = null): void
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($company, $user, $actor, $reason, $ip): void {
            $control = $this->controlRow($user);
            $wasBlocked = $control->blocked_at !== null;

            $control->blocked_reason = null;
            $control->blocked_at = null;
            $control->blocked_by = null;
            $control->failed_attempts = 0;
            $control->locked_until = null;
            $control->updated_by = $actor->id;
            $control->save();

            $user->is_active = true;
            $user->save();

            $this->recordAudit($company->id, $actor->id, 'login.unblocked', [
                'is_active' => false,
                'blocked_reason' => $wasBlocked ? 'blocked' : null,
            ], [
                'is_active' => true,
                'blocked_reason' => null,
            ], $reason, $ip);
        });
    }

    /**
     * Force the target's next request back to /login by deleting their rows
     * from the `sessions` table. The acting Super-Admin's own session is never
     * touched — refusing that is a hard guard, not a filter.
     */
    public function revokeSessions(Company $company, User $user, User $actor, string $reason, ?string $ip = null): int
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);

        if ($user->is($actor)) {
            throw new SuperAdminException('You cannot revoke your own sessions — you would be signed out of this screen.');
        }

        return DB::transaction(function () use ($company, $user, $actor, $reason, $ip): int {
            $deleted = $this->dropSessions($user);

            $this->recordAudit($company->id, $actor->id, 'sessions.revoked', null, [
                'sessions_deleted' => $deleted,
                'user_id' => $user->id,
            ], $reason, $ip);

            return $deleted;
        });
    }

    /**
     * Turn the "must change password at next sign-in" flag on or off.
     * Enforcement of the flag is Phase 26's forced-password screen; 25 only
     * guarantees the column exists and is honoured.
     */
    public function setForceChange(Company $company, User $user, bool $force, User $actor, string $reason, ?string $ip = null): void
    {
        $this->assertOwned($company, $user);
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($company, $user, $force, $actor, $reason, $ip): void {
            $before = (bool) $user->must_change_password;

            $user->must_change_password = $force;
            $user->save();

            $this->recordAudit($company->id, $actor->id, $force ? 'force_change.set' : 'force_change.cleared', [
                'must_change_password' => $before,
            ], [
                'must_change_password' => $force,
            ], $reason, $ip);
        });
    }

    /**
     * Every method resolves `{company}` and refuses a user that does not
     * belong to it — a cross-company id is a 403, never a silent no-op.
     * Returns the trimmed reason so callers can chain.
     */
    private function assertOwned(Company $company, User $user): void
    {
        abort_unless($user->company_id === $company->id, 403, 'That login belongs to a different company.');
    }

    private function controlRow(User $user): XUserControl
    {
        return XUserControl::query()->firstOrNew(['user_id' => $user->id]);
    }

    /**
     * Delete every `sessions` row owned by the user and return how many went.
     */
    private function dropSessions(User $user): int
    {
        return (int) DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function requireAssignableRole(mixed $role): string
    {
        $role = trim((string) $role);

        if ($role === 'super-admin') {
            throw new SuperAdminException('Super-Admin cannot be granted from this screen — it is granted only by the platform administrator.');
        }

        if (! in_array($role, self::ASSIGNABLE_ROLES, true)) {
            throw new SuperAdminException('Choose viewer, operator, manager or admin.');
        }

        return $role;
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required for Super-Admin login updates.');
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
