<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\Rls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel only, after authentication: superadmins see all tenants.
 */
final class BypassRls
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_superadmin, 403);

        return Rls::bypass(fn () => $next($request));
    }
}
