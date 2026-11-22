<?php

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Foreign key checks ignore RLS, so the database itself must forbid a row of tenant A
// pointing at a parent row of tenant B.
beforeEach(function () {
    [$this->a, $this->staffA, $this->offerA, $this->customerA] = bookingFixture();
    $this->b = Tenant::factory()->create();
    [$this->staffB, $this->offerB, $this->customerB] = app(CurrentTenant::class)->run($this->b, fn () => [
        StaffMember::factory()->create(), Offer::factory()->create(), Customer::factory()->create(),
    ]);
    app(CurrentTenant::class)->set($this->a);
});

function refusedInDb(Closure $write): void
{
    expect(fn () => DB::transaction($write))->toThrow(QueryException::class);
}

it('refuses an appointment that points at another tenant\'s staff, offer or customer', function (string $field) {
    $ids = ['staff_member_id' => $this->staffA->id, 'offer_id' => $this->offerA->id, 'customer_id' => $this->customerA->id];
    $foreign = ['staff_member_id' => $this->staffB->id, 'offer_id' => $this->offerB->id, 'customer_id' => $this->customerB->id];

    refusedInDb(fn () => Appointment::factory()->create([$field => $foreign[$field]] + $ids + [
        'starts_at' => '2027-01-04 07:00:00+00', 'ends_at' => '2027-01-04 07:30:00+00', 'blocked_until' => '2027-01-04 07:30:00+00',
    ]));
})->with(['staff_member_id', 'offer_id', 'customer_id']);

it('refuses working hours and time off for another tenant\'s staff', function () {
    refusedInDb(fn () => WorkingHour::create(['staff_member_id' => $this->staffB->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '10:00']));
    refusedInDb(fn () => TimeOff::create(['staff_member_id' => $this->staffB->id, 'starts_at' => '2027-01-04 07:00:00+00', 'ends_at' => '2027-01-04 08:00:00+00']));
});

it('refuses linking an offer to another tenant\'s staff', function () {
    refusedInDb(fn () => $this->offerA->staffMembers()->attach($this->staffB->id));
});
