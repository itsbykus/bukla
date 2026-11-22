<?php

namespace App\Tenancy;

use App\Billing\Entitlements;
use App\Enums\Limit;
use App\Models\StaffMember;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

/** Plan limit on active staff members (inactive ones do not count; null limit = unlimited). */
final class StaffLimit
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly CurrentTenant $current,
    ) {}

    public function canAdd(Tenant $tenant): bool
    {
        $limit = $this->entitlements->limit($tenant, Limit::Staff);

        return $limit === null || $this->activeCount($tenant) < $limit;
    }

    public function assertCanActivate(Tenant $tenant): void
    {
        if (! $this->canAdd($tenant)) {
            throw ValidationException::withMessages([
                'is_active' => __('staff.limit_reached', ['limit' => $this->entitlements->limit($tenant, Limit::Staff)]),
            ]);
        }
    }

    private function activeCount(Tenant $tenant): int
    {
        return $this->current->run($tenant, fn () => StaffMember::where('is_active', true)->count());
    }
}
