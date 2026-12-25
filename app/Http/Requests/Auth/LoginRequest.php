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

namespace App\Http\Requests\Auth;

use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The field is named `email` for backward compatibility (the form, the
     * error bag and the throttling key all address it), but it accepts a
     * login username as well as an email address — see authenticate().
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Resolve the submitted identifier (username or email) down to the
        // canonical email, so Auth::attempt() can keep using its default
        // `email` credential column. An unknown identifier stays as typed and
        // simply fails to match, producing the generic auth.failed message.
        $identifier = (string) $this->input('email');
        $candidate = $this->findUser($identifier);

        // Phase 26.3 — per-company policy checks that must happen BEFORE the
        // credentials are tried: a locked-out account cannot sign in even with
        // the right password, and a company that turned "Remember me" off
        // refuses the ticked box outright.
        if ($candidate instanceof User) {
            $this->assertNotLockedOut($candidate);
            $this->assertRememberAllowed($candidate);
        }

        $credentials = [
            'email' => $candidate?->email ?? $identifier,
            'password' => (string) $this->input('password'),
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            // Phase 26.3 — the per-company wrong-attempt counter (the IP-based
            // RateLimiter above stays as the first line of defence).
            if ($candidate instanceof User) {
                $this->recordFailedAttempt($candidate);
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $user = Auth::user();

        // Phase 25.4 — a blocked login (users.is_active = false, set by the
        // Super-Admin "Company Logins & Access" centre) is refused AFTER the
        // credentials matched, so the message is specific instead of the
        // generic "email or password is incorrect".
        if ($user instanceof User && ! (bool) $user->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'This login has been blocked by the platform administrator.',
            ]);
        }

        if ($user instanceof User
            && $user->company_id !== null
            && ! $user->hasRole('super-admin')
            && Company::query()->whereKey($user->company_id)->where('is_active', false)->exists()
        ) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Your company account is currently inactive. Please contact the platform administrator.',
            ]);
        }

        if ($user instanceof User
            && $user->company_id !== null
            && ! $user->hasRole('super-admin')
            && (
                Company::query()->whereKey($user->company_id)->whereNotNull('suspended_at')->exists()
                || app(SuperAdminControlResolver::class)->operationalStatus((int) $user->company_id) === XBusinessProfile::STATUS_SUSPENDED
            )
        ) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Your company account has been suspended by the platform administrator.',
            ]);
        }

        // Phase 25.4 — "when did they last sign in", stamped on the login path
        // itself. Additive and guarded: it never blocks the login, and `User`
        // is not an audited model, so no audit row is written per sign-in.
        if ($user instanceof User) {
            $this->clearLockout($user);

            $user->forceFill(['last_login_at' => now()])->save();

            // Phase 26.3 — start of this session's per-company window; the
            // EnforceLoginPolicy middleware ends it after `session_minutes`.
            $this->session()->put('login_policy_at', now()->toDateTimeString());
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Look up the login belonging to a username or email identifier.
     */
    private function findUser(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        return User::query()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->first();
    }

    /**
     * Phase 26.3 — refuse an account the Super-Admin / policy has locked out.
     *
     * @throws ValidationException
     */
    private function assertNotLockedOut(User $user): void
    {
        $control = XUserControl::query()->where('user_id', $user->id)->first();

        if ($control === null || $control->locked_until === null || ! $control->locked_until->isFuture()) {
            return;
        }

        // Whole minutes left, rounded up so the message never says "0 minutes".
        $seconds = $control->locked_until->getTimestamp() - now()->getTimestamp();
        $minutes = max(1, (int) ceil($seconds / 60));

        throw ValidationException::withMessages([
            'email' => "Too many wrong attempts. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').'.',
        ]);
    }

    /**
     * Phase 26.3 — `allow_remember_me = false` rejects the ticked box on the
     * server even though the checkbox is hidden from the form.
     *
     * @throws ValidationException
     */
    private function assertRememberAllowed(User $user): void
    {
        if (! $this->boolean('remember')) {
            return;
        }

        $policy = app(SuperAdminControlResolver::class)->loginPolicy($user->company_id);

        if ((bool) ($policy['allow_remember_me'] ?? true)) {
            return;
        }

        throw ValidationException::withMessages([
            'remember' => 'Remember me is turned off for this company — untick the box and sign in.',
        ]);
    }

    /**
     * Phase 26.3 — count one wrong password against the company's policy and
     * lock the account for `lockout_minutes` once `lockout_attempts` is hit.
     * The counter row is created lazily, exactly like a block or a lock.
     */
    private function recordFailedAttempt(User $user): void
    {
        $policy = app(SuperAdminControlResolver::class)->loginPolicy($user->company_id);
        $attempts = max(1, (int) ($policy['lockout_attempts'] ?? 5));
        $minutes = max(1, (int) ($policy['lockout_minutes'] ?? 15));

        $control = XUserControl::query()->firstOrNew(['user_id' => $user->id]);
        $control->failed_attempts = (int) $control->failed_attempts + 1;

        if ($control->failed_attempts >= $attempts) {
            // Lock, then restart the count so the next window behaves the same
            // way after `lockout_minutes` has passed.
            $control->failed_attempts = 0;
            $control->locked_until = now()->addMinutes($minutes);
        }

        $control->save();
    }

    /**
     * A successful sign-in always clears the wrong-attempt counter and any lock
     * still standing on the row.
     */
    private function clearLockout(User $user): void
    {
        $control = XUserControl::query()->where('user_id', $user->id)->first();

        if ($control === null || ((int) $control->failed_attempts === 0 && $control->locked_until === null)) {
            return;
        }

        $control->failed_attempts = 0;
        $control->locked_until = null;
        $control->save();
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
