<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\Rls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel only, after authentication: superadmins see all tenants.
 *
 * The bypass stays on for the whole request (Livewire runs the component after
 * re-running persistent middleware) and is switched off in terminate().
 */
final class BypassRls
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_superadmin, 403);

        Rls::setBypass(true);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        Rls::setBypass(false);
    }
}
