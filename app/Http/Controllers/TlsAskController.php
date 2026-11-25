<?php

namespace App\Http\Controllers;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Caddy on-demand TLS "ask" (spec §13): a certificate only for a verified, entitled custom domain
 * or an active tenant's {slug}.{app_domain}. Only the proxy on this host may ask.
 */
final class TlsAskController
{
    public function __invoke(Request $request): Response
    {
        // Addresses or subnets (CIDR): the proxy's container IP changes, its Docker network does not.
        abort_unless(IpUtils::checkIp((string) $request->ip(), config('bukla.tls_ask_ips')), 403);

        $host = strtolower((string) $request->query('domain'));
        $suffix = '.'.config('bukla.app_domain');
        $slug = str_ends_with($host, $suffix) ? substr($host, 0, -strlen($suffix)) : null;

        $allowed = $slug !== null
            ? $slug !== '' && ! str_contains($slug, '.') && Tenant::query()->where('slug', $slug)->where('status', TenantStatus::Active)->exists()
            : $host !== '' && TenantDomain::servedTenant($host) !== null;

        abort_unless($allowed, 404);

        return response('ok');
    }
}
