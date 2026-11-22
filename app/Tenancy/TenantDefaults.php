<?php

namespace App\Tenancy;

use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Models\User;
use App\Models\WorkingHour;

/**
 * Sensible starting data so a new tenant can take bookings within the 5-minute setup:
 * the owner as the first staff member, Mon–Sat 09:00–18:00, and an empty Bio profile.
 */
final class TenantDefaults
{
    public const WEEKDAYS = [1, 2, 3, 4, 5, 6];

    public const OPENS = '09:00';

    public const CLOSES = '18:00';

    public function __construct(private readonly CurrentTenant $current) {}

    public function apply(Tenant $tenant, User $owner): void
    {
        $this->current->run($tenant, function () use ($tenant, $owner) {
            $staff = StaffMember::create(['user_id' => $owner->id, 'name' => $owner->name]);

            foreach (self::WEEKDAYS as $weekday) {
                WorkingHour::create([
                    'staff_member_id' => $staff->id, 'weekday' => $weekday,
                    'starts_at' => self::OPENS, 'ends_at' => self::CLOSES,
                ]);
            }

            TenantProfile::create(['headline' => $tenant->name]);
        });
    }
}
