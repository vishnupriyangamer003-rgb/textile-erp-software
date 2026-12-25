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

namespace App\Http\Controllers\SuperAdmin\Concerns;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RedirectsToStudioTab
{
    /**
     * Redirect back into the unified Software Studio tab when submitted from
     * the Studio UI, or fall back to the legacy direct route otherwise.
     */
    protected function studioOrRoute(Request $request, Company $company, string $fallbackRoute): RedirectResponse
    {
        $tab = $request->input('_studio_tab');

        if (is_string($tab) && $tab !== '') {
            return redirect()->route('superadmin.studio.show', ['company' => $company, 'tab' => $tab]);
        }

        return redirect()->route($fallbackRoute, $company);
    }
}
