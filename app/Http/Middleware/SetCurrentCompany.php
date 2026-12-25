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

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active company for this request and binds it as CurrentCompany.
 *
 * Resolution order:
 *   1. session('current_company_id')           — explicit switch via the company switcher
 *   2. $user->company_id                        — the user's home company
 *   3. first active company                     — single-company / first-run installs
 *
 * A stale or deactivated company id falls through instead of erroring, so an
 * archived company can never wedge a user's session.
 */
class SetCurrentCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            app()->instance(CurrentCompany::class, CurrentCompany::none());

            return $next($request);
        }

        $perTab = (bool) $request->attributes->get('erp_tab_user_resolved', false);
        $companyId = $perTab
            ? ($request->session()->get("erp_company_by_user.{$user->id}") ?: $user->company_id)
            : ($request->session()->get('current_company_id') ?: $user->company_id);

        $company = $companyId
            ? Company::query()->find($companyId)
            : null;

        if ($company === null || ! $company->is_active) {
            $company = Company::query()->active()->first();
        }

        if ($company !== null) {
            $request->session()->put("erp_company_by_user.{$user->id}", $company->id);
            if (! $perTab) {
                $request->session()->put('current_company_id', $company->id);
            }
        } else {
            $request->session()->forget("erp_company_by_user.{$user->id}");
            if (! $perTab) {
                $request->session()->forget('current_company_id');
            }
        }

        app()->instance(CurrentCompany::class, new CurrentCompany($company));

        return $next($request);
    }
}
