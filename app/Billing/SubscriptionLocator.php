<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;

/**
 * Which tenant a subscription return or webhook belongs to. Like OrderLocator: one narrow
 * read with RLS bypassed (id, tenant_id), everything else inside that tenant's context.
 */
final class SubscriptionLocator
{
    /** @return array{0: Tenant, 1: int}|null */
    public function byToken(?string $token): ?array
    {
        return $this->find('provider_token', $token);
    }

    /** @return array{0: Tenant, 1: int}|null */
    public function byRef(?string $ref): ?array
    {
        return $this->find('provider_subscription_ref', $ref);
    }

    private function find(string $column, ?string $value): ?array
    {
        if ($value === null || $value === '' || strlen($value) > 255) {
            return null;
        }

        $row = Rls::bypass(fn () => Subscription::query()->withoutGlobalScope(TenantScope::class)
            ->where($column, $value)->first(['id', 'tenant_id']));
        $tenant = $row ? Tenant::query()->find($row->tenant_id) : null;

        return $tenant ? [$tenant, $row->id] : null;
    }
}
