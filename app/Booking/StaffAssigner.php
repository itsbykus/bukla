<?php

namespace App\Booking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\StaffMember;
use Carbon\CarbonImmutable;

/** "Farketmez": the free staff member with the fewest appointments that day; ties by sort, then id. */
final class StaffAssigner
{
    /** @param list<int> $staffIds non-empty */
    public function pick(array $staffIds, CarbonImmutable $localDate): StaffMember
    {
        $dayStart = $localDate->startOfDay();

        $load = Appointment::query()
            ->whereIn('staff_member_id', $staffIds)
            ->whereIn('status', AppointmentStatus::active())
            ->where('starts_at', '>=', $dayStart->utc())
            ->where('starts_at', '<', $dayStart->addDay()->utc())
            ->groupBy('staff_member_id')
            ->selectRaw('staff_member_id, count(*) as n')
            ->pluck('n', 'staff_member_id');

        return StaffMember::query()->whereKey($staffIds)->get()
            ->sortBy([fn ($a, $b) => ($load[$a->id] ?? 0) <=> ($load[$b->id] ?? 0), ['sort', 'asc'], ['id', 'asc']])
            ->first();
    }
}
