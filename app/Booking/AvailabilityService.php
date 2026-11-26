<?php

namespace App\Booking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ExternalBusyBlock;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bookable start times for a service on one local day.
 *
 * Working hours are local wall-clock times in the tenant's timezone; candidate starts are
 * stepped in UTC from each range start, so real durations stay correct across DST changes.
 * Requires the tenant context (all queries go through tenant scope + RLS).
 */
final class AvailabilityService
{
    /**
     * @param  int|null  $minNoticeMinutes  override of the tenant's minimum notice (the esnaf panel uses 0
     *                                      for phone bookings); past times are never offered either way
     * @param  int|null  $ignoreAppointmentId  an appointment being moved: its own time does not count as busy
     * @return list<Slot>
     */
    public function slots(Offer $offer, CarbonImmutable $localDate, ?StaffMember $staff = null, ?CarbonImmutable $now = null, ?int $minNoticeMinutes = null, ?int $ignoreAppointmentId = null): array
    {
        if (! $offer->isBookableService()) {
            return [];
        }

        $tenant = $offer->tenant;
        $tz = $tenant->timezone;
        $now ??= CarbonImmutable::now('UTC');
        $date = CarbonImmutable::parse($localDate->format('Y-m-d'), $tz)->startOfDay();
        $today = $now->setTimezone($tz)->startOfDay();

        if ($date->lt($today) || $date->gt($today->addDays($tenant->booking_max_advance_days))) {
            return [];
        }

        $members = $this->eligibleStaff($offer, $staff, $date->isoWeekday());
        if ($members->isEmpty()) {
            return [];
        }

        $duration = $offer->duration_minutes;
        $block = $duration + $offer->buffer_minutes;
        $step = max(1, $tenant->booking_slot_step_minutes);
        $earliest = $now->addMinutes(max(0, $minNoticeMinutes ?? $tenant->booking_min_notice_minutes));
        [$busy, $off] = $this->busyIntervals($members->modelKeys(), $date->utc()->subMinutes($block), $date->addDay()->utc()->addMinutes($block), $ignoreAppointmentId);

        $free = [];
        foreach ($members as $member) {
            foreach ($member->workingHours as $range) {
                $rangeStart = $date->setTimeFromTimeString($range->starts_at)->utc();
                $rangeEnd = $date->setTimeFromTimeString($range->ends_at)->utc();

                for ($t = $rangeStart; $t->addMinutes($block)->lte($rangeEnd); $t = $t->addMinutes($step)) {
                    if ($t->lt($earliest)
                        || $this->overlaps($busy[$member->id] ?? [], $t, $t->addMinutes($block))
                        || $this->overlaps($off[$member->id] ?? [], $t, $t->addMinutes($duration))) {
                        continue;
                    }
                    $free[$t->getTimestamp()][$member->id] = true;
                }
            }
        }

        ksort($free);

        return array_map(
            fn (int $ts, array $ids) => new Slot(CarbonImmutable::createFromTimestampUTC($ts), array_keys($ids)),
            array_keys($free),
            $free,
        );
    }

    public function isOffered(Offer $offer, CarbonImmutable $startUtc, ?StaffMember $staff, ?CarbonImmutable $now = null, ?int $minNoticeMinutes = null, ?int $ignoreAppointmentId = null): bool
    {
        $localDate = $startUtc->setTimezone($offer->tenant->timezone)->startOfDay();

        foreach ($this->slots($offer, $localDate, $staff, $now, $minNoticeMinutes, $ignoreAppointmentId) as $slot) {
            if ($slot->start->equalTo($startUtc)) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<int, StaffMember> active staff linked to the offer, with that weekday's hours */
    private function eligibleStaff(Offer $offer, ?StaffMember $staff, int $weekday): Collection
    {
        $query = $offer->staffMembers()
            ->where('staff_members.is_active', true)
            ->with(['workingHours' => fn ($q) => $q->where('weekday', $weekday)]);

        if ($staff !== null) {
            $query->whereKey($staff->getKey());
        }

        return $query->get();
    }

    /**
     * @param  list<int>  $staffIds
     * @return array{0: array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>, 1: array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>}
     */
    private function busyIntervals(array $staffIds, CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreAppointmentId = null): array
    {
        $busy = Appointment::query()
            ->whereIn('staff_member_id', $staffIds)
            ->when($ignoreAppointmentId, fn ($q) => $q->whereKeyNot($ignoreAppointmentId))
            ->whereIn('status', AppointmentStatus::active())
            ->where('starts_at', '<', $to)->where('blocked_until', '>', $from)
            ->get(['staff_member_id', 'starts_at', 'blocked_until'])
            ->groupBy('staff_member_id')
            ->map(fn ($rows) => $rows->map(fn ($a) => [$a->starts_at, $a->blocked_until])->all())
            ->all();

        $off = TimeOff::query()
            ->whereIn('staff_member_id', $staffIds)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->get(['staff_member_id', 'starts_at', 'ends_at'])
            ->groupBy('staff_member_id')
            ->map(fn ($rows) => $rows->map(fn ($o) => [$o->starts_at, $o->ends_at])->all())
            ->all();

        // Busy times from a connected Google Calendar count like time off (Faz 7).
        ExternalBusyBlock::query()
            ->whereIn('staff_member_id', $staffIds)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->get(['staff_member_id', 'starts_at', 'ends_at'])
            ->each(function (ExternalBusyBlock $block) use (&$off) {
                $off[$block->staff_member_id][] = [$block->starts_at, $block->ends_at];
            });

        return [$busy, $off];
    }

    /** @param list<array{0: CarbonImmutable, 1: CarbonImmutable}> $intervals half-open [start, end) */
    private function overlaps(array $intervals, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($s->lt($end) && $e->gt($start)) {
                return true;
            }
        }

        return false;
    }
}
