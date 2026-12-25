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
use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Single transactional writer for `x_login_policies` (PLAN Phase 26.4).
 *
 * Mirrors {@see SuperAdminControlService} and {@see TrashService}: the row is
 * created lazily on the first save (`firstOrNew`), every numeric field is
 * clamped into `XLoginPolicy::CLAMPS`, ONE immutable `XControlAudit` row with
 * `control_area = 'login_policy'` is written in the same transaction, and the
 * resolver cache is flushed so the very next login enforces the new rules.
 */
class LoginPolicyService
{
    public const CONTROL_AREA = 'login_policy';

    public function __construct(private readonly SuperAdminControlResolver $resolver) {}

    /**
     * @param  array<string, mixed>  $data  validated policy fields (+ `reason`)
     *
     * @throws SuperAdminException when the reason is blank
     */
    public function save(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XLoginPolicy
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new SuperAdminException('A change reason is required to change a login policy.');
        }

        return DB::transaction(function () use ($company, $data, $actor, $reason, $ip): XLoginPolicy {
            $policy = XLoginPolicy::query()->firstOrNew(['company_id' => $company->id]);
            $before = $policy->exists ? $policy->toPolicy() : null;

            foreach (array_keys(XLoginPolicy::DEFAULTS) as $key) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }

                $policy->{$key} = XLoginPolicy::clamp($key, $data[$key]);
            }

            $policy->company_id = $company->id;
            $policy->updated_by = $actor->id;
            $policy->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => $before === null ? 'login_policy.created' : 'login_policy.updated',
                'before_state' => $before,
                'after_state' => $policy->toPolicy(),
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);

            // Next login / validation reads the new rules immediately.
            $this->resolver->forget($company->id);

            return $policy;
        });
    }
}
