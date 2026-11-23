<?php

namespace App\Billing;

use App\Enums\Limit;
use App\Enums\MembershipRole;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/**
 * After a plan change (spec §11): active staff above the new limit become inactive, nothing is
 * deleted. The owner's own staff record stays first, then the oldest. Future appointments of
 * deactivated staff stay; only new bookings stop. Every other plan difference (domain, own
 * payment account, memberships, branding) is checked live and needs no data change.
 */
final class ApplyPlanLimits
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly CurrentTenant $current,
    ) {}

    /** @return int how many staff members were deactivated */
    public function handle(Tenant $tenant): int
    {
        $limit = $this->entitlements->limit($tenant, Limit::Staff);
        if ($limit === null) {
            return 0;
        }

        $ownerIds = $tenant->users()->wherePivot('role', MembershipRole::Owner->value)->pluck('users.id')->all();

        return $this->current->run($tenant, function () use ($limit, $ownerIds) {
            $keep = StaffMember::query()->where('is_active', true)
                ->orderByRaw('CASE WHEN user_id IN ('.implode(',', array_map('intval', $ownerIds ?: [0])).') THEN 0 ELSE 1 END')
                ->orderBy('id')->limit($limit)->pluck('id');

            return StaffMember::query()->where('is_active', true)->whereNotIn('id', $keep)->update(['is_active' => false]);
        });
    }
}
