<?php

use App\Booking\AvailabilityService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\StaffMember;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

// Monday 2027-01-04 09:00 in Europe/Istanbul (UTC+3, no DST).
const AV_NOW = '2027-01-04 06:00:00';

function localTimes(array $slots, string $tz = 'Europe/Istanbul'): array
{
    return array_map(fn ($s) => $s->start->setTimezone($tz)->format('H:i'), $slots);
}

function day(string $date, string $tz = 'Europe/Istanbul'): CarbonImmutable
{
    return CarbonImmutable::parse($date, $tz)->startOfDay();
}

beforeEach(function () {
    [$this->tenant, $this->staff, $this->offer, $this->customer] = bookingFixture(['booking_min_notice_minutes' => 0]);
    app(CurrentTenant::class)->set($this->tenant);
    $this->now = CarbonImmutable::parse(AV_NOW, 'UTC');
    $this->av = app(AvailabilityService::class);
});

function book(StaffMember $staff, $offer, $customer, string $startLocal, int $minutes, AppointmentStatus $status = AppointmentStatus::Confirmed): void
{
    $start = CarbonImmutable::parse($startLocal, 'Europe/Istanbul')->utc();
    Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
        'starts_at' => $start, 'ends_at' => $start->addMinutes($minutes), 'blocked_until' => $start->addMinutes($minutes),
        'status' => $status,
    ]);
}

it('offers every step inside working hours', function () {
    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect($times[0])->toBe('09:00')->and(end($times))->toBe('17:30')->and(count($times))->toBe(35);
});

it('honours the buffer after a service', function () {
    $this->offer->update(['buffer_minutes' => 15]);

    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect(end($times))->toBe('17:15');
});

it('skips times taken by an active appointment but not by a cancelled one', function () {
    book($this->staff, $this->offer, $this->customer, '2027-01-04 10:00', 30);
    book($this->staff, $this->offer, $this->customer, '2027-01-04 14:00', 30, AppointmentStatus::Cancelled);

    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect($times)->toContain('09:30', '10:30', '14:00')
        ->not->toContain('09:45', '10:00', '10:15');
});

it('skips time off', function () {
    TimeOff::create([
        'staff_member_id' => $this->staff->id,
        'starts_at' => CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Istanbul')->utc(),
        'ends_at' => CarbonImmutable::parse('2027-01-04 11:00', 'Europe/Istanbul')->utc(),
    ]);

    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect($times)->toContain('09:30', '11:00')->not->toContain('09:45', '10:00', '10:45');
});

it('respects minimum notice', function () {
    $this->tenant->update(['booking_min_notice_minutes' => 60]);
    $now = CarbonImmutable::parse('2027-01-04 06:10:00', 'UTC'); // 09:10 local

    expect(localTimes($this->av->slots($this->offer->fresh(), day('2027-01-04'), now: $now))[0])->toBe('10:15');
});

it('returns nothing beyond the maximum advance window', function () {
    expect($this->av->slots($this->offer, day('2027-03-06'), now: $this->now))->toBe([])   // today + 61
        ->and($this->av->slots($this->offer, day('2027-03-05'), now: $this->now))->not->toBe([]); // today + 60 (Friday)
});

it('returns nothing for a past day', function () {
    expect($this->av->slots($this->offer, day('2027-01-02'), now: $this->now))->toBe([]);
});

it('returns nothing on a day without working hours', function () {
    expect($this->av->slots($this->offer, day('2027-01-10'), now: $this->now))->toBe([]); // Sunday
});

it('splits ranges around a break', function () {
    WorkingHour::where('staff_member_id', $this->staff->id)->where('weekday', 1)->delete();
    WorkingHour::create(['staff_member_id' => $this->staff->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00']);
    WorkingHour::create(['staff_member_id' => $this->staff->id, 'weekday' => 1, 'starts_at' => '13:00', 'ends_at' => '18:00']);

    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect($times)->toContain('11:30', '13:00')->not->toContain('11:45', '12:00', '12:30');
});

it('merges staff for "anyone" and lists who is free', function () {
    $second = StaffMember::factory()->create(['name' => 'Emre']);
    WorkingHour::create(['staff_member_id' => $second->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '18:00']);
    $this->offer->staffMembers()->attach($second);
    book($this->staff, $this->offer, $this->customer, '2027-01-04 10:00', 30);

    $byTime = collect($this->av->slots($this->offer, day('2027-01-04'), now: $this->now))
        ->keyBy(fn ($s) => $s->start->setTimezone('Europe/Istanbul')->format('H:i'));

    expect($byTime['09:00']->staffIds)->toEqualCanonicalizing([$this->staff->id, $second->id])
        ->and($byTime['10:00']->staffIds)->toBe([$second->id]);
});

it('limits slots to one staff member when asked', function () {
    $second = StaffMember::factory()->create();
    $this->offer->staffMembers()->attach($second); // no working hours

    expect($this->av->slots($this->offer, day('2027-01-04'), $second, now: $this->now))->toBe([]);
});

it('does not spill into the next day', function () {
    WorkingHour::create(['staff_member_id' => $this->staff->id, 'weekday' => 1, 'starts_at' => '22:00', 'ends_at' => '23:59']);
    $this->offer->update(['duration_minutes' => 60]);

    $times = localTimes($this->av->slots($this->offer, day('2027-01-04'), now: $this->now));

    expect(end($times))->toBe('22:45')->and($times)->not->toContain('23:00');
});

it('handles a DST change day', function () {
    // Europe/Berlin springs forward 2027-03-28 02:00 → 03:00 (a Sunday).
    $this->tenant->update(['timezone' => 'Europe/Berlin', 'booking_slot_step_minutes' => 30]);
    WorkingHour::create(['staff_member_id' => $this->staff->id, 'weekday' => 7, 'starts_at' => '01:00', 'ends_at' => '05:00']);
    $this->offer->update(['duration_minutes' => 60]);
    $now = CarbonImmutable::parse('2027-03-01 00:00', 'UTC');

    $slots = $this->av->slots($this->offer->fresh(), day('2027-03-28', 'Europe/Berlin'), now: $now);
    $utc = array_map(fn ($s) => $s->start->format('Y-m-d H:i'), $slots);

    expect(localTimes($slots, 'Europe/Berlin'))->toBe(['01:00', '01:30', '03:00', '03:30', '04:00'])
        ->and(array_unique($utc))->toHaveCount(count($utc));
});

it('isOffered accepts an offered start and rejects off-step, past and taken ones', function () {
    book($this->staff, $this->offer, $this->customer, '2027-01-04 15:00', 30);
    $at = fn (string $local) => CarbonImmutable::parse($local, 'Europe/Istanbul')->utc();

    expect($this->av->isOffered($this->offer, $at('2027-01-04 10:00'), $this->staff, $this->now))->toBeTrue()
        ->and($this->av->isOffered($this->offer, $at('2027-01-04 10:00'), null, $this->now))->toBeTrue()
        ->and($this->av->isOffered($this->offer, $at('2027-01-04 10:07'), $this->staff, $this->now))->toBeFalse()
        ->and($this->av->isOffered($this->offer, $at('2027-01-04 08:30'), $this->staff, $this->now))->toBeFalse()
        ->and($this->av->isOffered($this->offer, $at('2027-01-04 15:00'), $this->staff, $this->now))->toBeFalse();
});

it('ignores inactive staff and staff not linked to the offer', function () {
    $this->staff->update(['is_active' => false]);
    $unlinked = StaffMember::factory()->create();
    WorkingHour::create(['staff_member_id' => $unlinked->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '18:00']);

    expect($this->av->slots($this->offer, day('2027-01-04'), now: $this->now))->toBe([]);
});

it('offers nothing for an inactive or non-service offer', function () {
    $this->offer->update(['is_active' => false]);

    expect($this->av->slots($this->offer, day('2027-01-04'), now: $this->now))->toBe([]);
});
