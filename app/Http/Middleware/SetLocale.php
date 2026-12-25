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

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the active company's configured UI locale (en, hi, gu, ta)
 * from the Super-Admin UI Theme resolver without extra DB queries.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = erp_theme()['locale'] ?? 'en';
        if (in_array($locale, ['en', 'hi', 'gu', 'ta'], true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
