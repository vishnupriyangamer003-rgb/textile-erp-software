<?php

namespace App\Http\Requests\Auth;

use App\Models\Company;
use App\Models\User;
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

        $credentials = [
            'email' => $this->resolveEmail($identifier) ?? $identifier,
            'password' => (string) $this->input('password'),
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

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

        // Phase 25.4 — "when did they last sign in", stamped on the login path
        // itself. Additive and guarded: it never blocks the login, and `User`
        // is not an audited model, so no audit row is written per sign-in.
        if ($user instanceof User) {
            $user->forceFill(['last_login_at' => now()])->save();
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Look up the email address belonging to a username or email identifier.
     */
    private function resolveEmail(string $identifier): ?string
    {
        if ($identifier === '') {
            return null;
        }

        return User::query()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->value('email');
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
