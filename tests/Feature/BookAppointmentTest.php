<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\PaymentMode;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\StaffMember;
use App\Models\WorkingHour;
use App\Tenancy\CurrentTenant;
use App\Tenancy\MissingTenantContext;
use Carbon\CarbonImmutable;

// Monday 2027-01-04 09:00 Istanbul; min notice 60 min → first bookable start 10:00.
beforeEach(function () {
    [$this->tenant, $this->staff, $this->offer, $this->customer] = bookingFixture();
    app(CurrentTenant::class)->set($this->tenant);
    $this->now = CarbonImmutable::parse('2027-01-04 06:00:00', 'UTC');
    $this->book = app(BookAppointment::class);
    $this->who = new CustomerData('Zeynep Kaya', '+905321234567', null);
});

function local(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Europe/Istanbul')->utc();
}

it('books an offered slot as confirmed and creates the customer', function () {
    $this->offer->update(['buffer_minutes' => 10, 'price_minor' => 45000]);

    $a = $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'), $this->who, LocationMode::InPerson, $this->now);

    expect($a->status)->toBe(AppointmentStatus::Confirmed)
        ->and($a->starts_at->equalTo(local('2027-01-04 10:00')))->toBeTrue()
        ->and($a->ends_at->equalTo(local('2027-01-04 10:30')))->toBeTrue()
        ->and($a->blocked_until->equalTo(local('2027-01-04 10:40')))->toBeTrue()
        ->and($a->price_minor)->toBe(45000)
        ->and($a->currency)->toBe('TRY')
        ->and($a->customer->phone)->toBe('+905321234567')
        ->and($a->customer->name)->toBe('Zeynep Kaya');
});

// Phones are not verified yet (OTP comes in Faz 4): an unverified booking must not
// rewrite an existing customer's identity. What was typed is kept on the appointment.
it('reuses the customer by phone without overwriting their name or e-mail', function () {
    $existing = Customer::factory()->create(['phone' => '+905321234567', 'name' => 'Eski Ad', 'email' => 'eski@example.com']);
    $who = new CustomerData('Başka Biri', '+905321234567', 'baska@example.com');

    $a = $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'), $who, LocationMode::InPerson, $this->now);

    expect($a->customer_id)->toBe($existing->id)
        ->and($existing->fresh()->only(['name', 'email']))->toBe(['name' => 'Eski Ad', 'email' => 'eski@example.com'])
        ->and($a->booked_name)->toBe('Başka Biri');
});

it('fills a missing e-mail on an existing customer', function () {
    $existing = Customer::factory()->create(['phone' => '+905321234567', 'name' => 'Eski Ad', 'email' => null]);

    $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'),
        new CustomerData('Eski Ad', '+905321234567', 'yeni@example.com'), LocationMode::InPerson, $this->now);

    expect($existing->fresh()->email)->toBe('yeni@example.com');
});

it('rejects a start that is not an offered slot', function (string $startLocal) {
    $this->book->handle($this->offer, $this->staff, local($startLocal), $this->who, LocationMode::InPerson, $this->now);
})->with([
    'past' => '2027-01-04 08:00',
    'inside minimum notice' => '2027-01-04 09:30',
    'beyond maximum advance' => '2027-03-10 10:00',
    'off the step grid' => '2027-01-04 10:07',
    'outside working hours' => '2027-01-04 19:00',
])->throws(SlotNotOffered::class);

it('picks the least busy staff member for "anyone"', function () {
    $emre = StaffMember::factory()->create(['name' => 'Emre', 'sort' => 1]);
    WorkingHour::create(['staff_member_id' => $emre->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '18:00']);
    $this->offer->staffMembers()->attach($emre);
    $this->book->handle($this->offer, $this->staff, local('2027-01-04 11:00'), $this->who, LocationMode::InPerson, $this->now);

    $a = $this->book->handle($this->offer, null, local('2027-01-04 14:00'), $this->who, LocationMode::InPerson, $this->now);

    expect($a->staff_member_id)->toBe($emre->id);
});

it('breaks "anyone" ties by staff sort order', function () {
    $emre = StaffMember::factory()->create(['name' => 'Emre', 'sort' => 5]);
    WorkingHour::create(['staff_member_id' => $emre->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '18:00']);
    $this->offer->staffMembers()->attach($emre);

    $a = $this->book->handle($this->offer, null, local('2027-01-04 14:00'), $this->who, LocationMode::InPerson, $this->now);

    expect($a->staff_member_id)->toBe($this->staff->id);
});

it('turns an exclusion violation into SlotTaken', function () {
    // A rival booking lands between our availability check and our INSERT.
    $rivalStart = local('2027-01-04 10:00');
    Appointment::creating(function (Appointment $a) use ($rivalStart) {
        static $raced = false;
        if (! $raced && $a->starts_at->equalTo($rivalStart)) {
            $raced = true;
            Appointment::factory()->create([
                'staff_member_id' => $a->staff_member_id, 'offer_id' => $a->offer_id, 'customer_id' => $this->customer->id,
                'starts_at' => $rivalStart, 'ends_at' => $rivalStart->addMinutes(30), 'blocked_until' => $rivalStart->addMinutes(30),
            ]);
        }
    });

    $this->book->handle($this->offer, $this->staff, $rivalStart, $this->who, LocationMode::InPerson, $this->now);
})->throws(SlotTaken::class);

it('refuses paid services in this phase', function () {
    $this->offer->update(['payment_mode' => PaymentMode::Full]);

    $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'), $this->who, LocationMode::InPerson, $this->now);
})->throws(SlotNotOffered::class);

it('refuses a location the offer does not support', function () {
    $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'), $this->who, LocationMode::Online, $this->now);
})->throws(SlotNotOffered::class);

it('refuses to book without a tenant context', function () {
    app(CurrentTenant::class)->clear();

    $this->book->handle($this->offer, $this->staff, local('2027-01-04 10:00'), $this->who, LocationMode::InPerson, $this->now);
})->throws(MissingTenantContext::class);
