<?php

namespace App\Tenancy\Middleware;

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Esnaf panel: makes the Filament tenant the current tenant (scope + RLS).
 */
final class ApplyTenantContext
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Tenant) {
            $this->current->set($tenant);
        }

        return $next($request);
    }
}
