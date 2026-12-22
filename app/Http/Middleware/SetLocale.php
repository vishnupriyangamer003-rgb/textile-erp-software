<?php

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
