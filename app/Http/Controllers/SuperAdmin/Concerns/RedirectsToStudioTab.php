<?php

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
