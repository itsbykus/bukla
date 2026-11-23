<?php

namespace App\Payments\Checkout;

use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Illuminate\Support\Str;

/**
 * Finds which tenant a provider token belongs to. Callbacks and webhooks arrive without a
 * tenant, so this one look-up runs with RLS bypassed and reads only (id, tenant_id); all
 * further work happens inside CurrentTenant::run() for that tenant.
 */
final class OrderLocator
{
    /** @return array{0: Tenant, 1: string}|null the tenant and the order id */
    public function byToken(?string $token): ?array
    {
        if ($token === null || $token === '' || strlen($token) > 255) {
            return null;
        }

        $row = Rls::bypass(fn () => Order::query()->withoutGlobalScope(TenantScope::class)
            ->where('provider_token', $token)->first(['id', 'tenant_id']));
        $tenant = $row ? Tenant::query()->find($row->tenant_id) : null;

        return $tenant ? [$tenant, $row->id] : null;
    }

    /** Same narrow look-up by order id (digital download links, Faz 4). @return array{0: Tenant, 1: string}|null */
    public function byId(?string $orderId): ?array
    {
        if (! is_string($orderId) || ! Str::isUlid($orderId)) {
            return null;
        }

        $row = Rls::bypass(fn () => Order::query()->withoutGlobalScope(TenantScope::class)
            ->whereKey(strtolower($orderId))->first(['id', 'tenant_id']));
        $tenant = $row ? Tenant::query()->find($row->tenant_id) : null;

        return $tenant ? [$tenant, $row->id] : null;
    }
}
