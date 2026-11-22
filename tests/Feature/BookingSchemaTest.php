<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function appointmentAt(array $fx, string $start, string $end, array $extra = []): Appointment
{
    [, $staff, $offer, $customer] = $fx;

    return Appointment::factory()->create($extra + [
        'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
        'starts_at' => $start, 'ends_at' => $end, 'blocked_until' => $end,
    ]);
}

beforeEach(function () {
    $this->fx = bookingFixture();
    app(CurrentTenant::class)->set($this->fx[0]);
});

it('blocks overlapping appointments for the same staff member at the database level', function () {
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00');

    expect(fn () => DB::transaction(fn () => appointmentAt($this->fx, '2027-01-04 07:15:00+00', '2027-01-04 07:45:00+00')))
        ->toThrow(QueryException::class, 'appointments_no_overlap');
});

it('allows back-to-back appointments', function () {
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00');
    appointmentAt($this->fx, '2027-01-04 07:30:00+00', '2027-01-04 08:00:00+00');

    expect(Appointment::count())->toBe(2);
});

it('ignores cancelled appointments when checking overlaps', function () {
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00', ['status' => AppointmentStatus::Cancelled]);
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00');

    expect(Appointment::count())->toBe(2);
});

it('allows the same time for different staff members', function () {
    $other = StaffMember::factory()->create();
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00');
    appointmentAt($this->fx, '2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00', ['staff_member_id' => $other->id]);

    expect(Appointment::count())->toBe(2);
});

it('rejects working hours that end before they start', function () {
    expect(fn () => DB::transaction(fn () => WorkingHour::create([
        'staff_member_id' => $this->fx[1]->id, 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '09:00',
    ])))->toThrow(QueryException::class);
});

it('rejects a weekday outside 1-7', function () {
    expect(fn () => DB::transaction(fn () => WorkingHour::create([
        'staff_member_id' => $this->fx[1]->id, 'weekday' => 0, 'starts_at' => '09:00', 'ends_at' => '18:00',
    ])))->toThrow(QueryException::class);
});

it('stores the offer-staff link with the tenant id', function () {
    [$tenant, $staff, $offer] = $this->fx;

    expect(DB::table('offer_staff_member')->where(['offer_id' => $offer->id, 'staff_member_id' => $staff->id])->value('tenant_id'))
        ->toBe($tenant->id)
        ->and($offer->staffMembers()->pluck('staff_members.id')->all())->toBe([$staff->id]);
});

it('hides another tenant\'s booking data', function () {
    $other = Tenant::factory()->create();
    app(CurrentTenant::class)->run($other, fn () => Offer::factory()->create());

    expect(Offer::count())->toBe(1)
        ->and(DB::table('offers')->count())->toBe(1);
});
