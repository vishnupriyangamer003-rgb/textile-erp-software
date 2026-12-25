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

use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Phase 26.3 — ONE place that decides what a password must satisfy.
 *
 * Login, the Super-Admin create/reset screens, the profile password form, the
 * e-mail reset and the forced-change screen all read these rules, so the
 * per-company minimum can never drift apart between them.
 *
 * Everything here is a thin, side-effect-free read over
 * {@see SuperAdminControlResolver::loginPolicy()} — safe defaults when there is
 * no row, no company, or the table is missing.
 */
class PasswordPolicyService
{
    /**
     * @return array<string, int|bool|null>
     */
    public static function policy(?int $companyId): array
    {
        return app(SuperAdminControlResolver::class)->loginPolicy($companyId);
    }

    /**
     * The configured minimum password length for a company (default 8).
     */
    public static function minLength(?int $companyId): int
    {
        $min = self::policy($companyId)['password_min_length'] ?? XLoginPolicy::DEFAULTS['password_min_length'];

        return (int) $min;
    }

    /**
     * `null` = passwords never expire for this company.
     */
    public static function expiryDays(?int $companyId): ?int
    {
        $days = self::policy($companyId)['password_expiry_days'] ?? null;

        return $days === null ? null : (int) $days;
    }

    /**
     * Validation rules for a new/changed password, honouring the company's
     * minimum length. `confirmed` adds the `password_confirmation` pair used by
     * every self-service change form.
     *
     * @return array<int, string>
     */
    public static function rulesFor(?int $companyId, int $max = 255, bool $confirmed = false): array
    {
        $rules = ['required', 'string', 'min:'.self::minLength($companyId), 'max:'.$max];

        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    /**
     * Is this login's password older than the company's expiry window?
     *
     * `password_changed_at` is only stamped from Phase 25 onward, so a null
     * value falls back to `created_at` (the account's own age) instead of
     * treating every pre-existing login as expired at once.
     */
    public static function isExpired(User $user): bool
    {
        $days = self::expiryDays($user->company_id);

        if ($days === null) {
            return false;
        }

        $since = $user->password_changed_at ?? $user->created_at;

        if ($since === null) {
            return false;
        }

        if (! $since instanceof CarbonInterface) {
            $since = Carbon::parse($since);
        }

        return $since->lt(now()->subDays($days));
    }

    /**
     * May the login screen offer "Remember me" for this identifier?
     *
     * The login page cannot know the tenant before the identifier is typed, so
     * the box is always shown on a first visit and disappears from the very next
     * render once the submitted identifier resolves to a company that turned it
     * off — the POST itself is refused server-side regardless (PLAN §26.3).
     */
    public static function rememberAllowedFor(mixed $identifier): bool
    {
        if (! is_string($identifier)) {
            return true;
        }

        $identifier = trim($identifier);

        if ($identifier === '') {
            return true;
        }

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->first();

        if ($user === null) {
            return true;
        }

        return (bool) self::policy($user->company_id)['allow_remember_me'];
    }
}
