<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panels: use the signed-in user's language when it is a supported one.
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (in_array($locale, config('platform.locales'), true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
