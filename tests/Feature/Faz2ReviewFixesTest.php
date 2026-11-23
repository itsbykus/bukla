<?php

use App\Filament\Esnaf\Pages\Auth\Register;
use App\Filament\Esnaf\Resources\Customers\Pages\EditCustomer;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\EditOffer;
use App\Livewire\BookingSheet;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Filament\Actions\DeleteAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

function appointmentFor(array $fx, string $utcStart): Appointment
{
    [, $staff, $offer, $customer] = $fx;

    return Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
        'starts_at' => $utcStart, 'ends_at' => Carbon::parse($utcStart)->addMinutes(30), 'blocked_until' => Carbon::parse($utcStart)->addMinutes(30),
    ]);
}

// Important 1: deleting rows that appointments reference must not crash.
it('offers no delete for a service or customer that has appointments, and deletes unused ones', function () {
    $fx = bookingFixture();
    actAsEsnafFor($fx[0]);
    appointmentFor($fx, '2027-01-04 07:00:00');
    $unusedOffer = Offer::factory()->create();
    $unusedCustomer = Customer::factory()->create();

    livewire(EditOffer::class, ['record' => $fx[2]->getRouteKey()])->assertActionHidden(DeleteAction::class);
    livewire(EditCustomer::class, ['record' => $fx[3]->getRouteKey()])->assertActionHidden(DeleteAction::class);

    livewire(EditOffer::class, ['record' => $unusedOffer->getRouteKey()])->callAction(DeleteAction::class);
    livewire(EditCustomer::class, ['record' => $unusedCustomer->getRouteKey()])->callAction(DeleteAction::class);
    expect(Offer::find($unusedOffer->id))->toBeNull()->and(Customer::find($unusedCustomer->id))->toBeNull();
});

// Important 2: e-mail is case-insensitive everywhere.
it('logs in regardless of e-mail case', function () {
    User::factory()->create(['email' => 'ayse@example.com', 'password' => 'gizli-parola-123']);
    Filament::setCurrentPanel('esnaf');

    livewire(Login::class)->fillForm(['email' => 'Ayse@Example.COM', 'password' => 'gizli-parola-123'])
        ->call('authenticate')->assertHasNoFormErrors();

    expect(auth()->check())->toBeTrue();
});

it('refuses a sign-up that differs only by e-mail case with a form error', function () {
    User::factory()->create(['email' => 'ayse@example.com']);
    Filament::setCurrentPanel('esnaf');

    livewire(Register::class)
        ->fillForm(['name' => 'Ayşe', 'email' => 'AYSE@example.com', 'password' => 'gizli-parola-123', 'passwordConfirmation' => 'gizli-parola-123'])
        ->call('register')->assertHasFormErrors(['email']);
});

// Important 3: a new service is bookable without extra steps.
it('links a new service to all active staff by default', function () {
    $fx = bookingFixture();
    actAsEsnafFor($fx[0]);
    StaffMember::factory()->create(['is_active' => false]);

    livewire(CreateOffer::class)
        ->fillForm(['name' => 'Yeni Hizmet', 'price_minor' => '300', 'duration_minutes' => 30, 'location_mode' => 'in_person'])
        ->call('create')->assertHasNoFormErrors();

    expect(Offer::where('name', 'Yeni Hizmet')->sole()->staffMembers()->pluck('staff_members.id')->all())->toBe([$fx[1]->id]);
});

// Important 4 + re-graded minors: the public booking endpoint.
function sheetFor($tenant, $offer): Testable
{
    app(CurrentTenant::class)->clear();

    return Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])->call('openFor', $offer->id);
}

it('throttles bookings per visitor and tenant', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    RateLimiter::clear("booking:{$tenant->id}:127.0.0.1");

    foreach (['10:00', '10:30', '11:00', '11:30', '12:00'] as $i => $time) {
        sheetFor($tenant, $offer)->set('time', $time)->call('next')->set('name', 'Kişi '.$i)->set('phone', '0532 100 00 0'.$i)->call('book')->passOtp()->assertSet('step', 'done');
    }

    sheetFor($tenant, $offer)->set('time', '13:00')->call('next')->set('name', 'Altıncı')->set('phone', '0532 100 00 09')->call('book')->passOtp()
        ->assertSet('step', 'details')->assertSee(__('booking.errors.too_many'));
    Carbon::setTestNow();
});

it('limits open future bookings per phone', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();

    foreach (['10:00', '11:00', '12:00'] as $time) {
        RateLimiter::clear("booking:{$tenant->id}:127.0.0.1");
        sheetFor($tenant, $offer)->set('time', $time)->call('next')->set('name', 'Aynı')->set('phone', '0532 555 55 55')->call('book')->passOtp()->assertSet('step', 'done');
    }

    RateLimiter::clear("booking:{$tenant->id}:127.0.0.1");
    sheetFor($tenant, $offer)->set('time', '13:00')->call('next')->set('name', 'Aynı')->set('phone', '0532 555 55 55')->call('book')->passOtp()
        ->assertSee(__('booking.errors.phone_limit', ['max' => 3]));
    Carbon::setTestNow();
});

it('refuses a chosen staff member that no longer exists instead of booking someone else', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();

    sheetFor($tenant, $offer)->set('staffId', 999999)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep')->set('phone', '05321234567')->call('book')->passOtp()
        ->assertSee(__('booking.errors.unavailable'));

    app(CurrentTenant::class)->set($tenant);
    expect(Appointment::count())->toBe(0);
    Carbon::setTestNow();
});

it('handles two first bookings from the same new phone at once', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    // The rival commits between our look-up (no customer yet) and our insert, like a parallel request.
    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced, $tenant) {
        if (! $raced && str_starts_with($query->sql, 'select * from "customers"') && str_contains($query->sql, '"phone"')) {
            $raced = true;
            DB::table('customers')->insert([
                'tenant_id' => $tenant->id, 'name' => 'Önce gelen', 'phone' => '+905321234567', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    sheetFor($tenant, $offer)->set('time', '10:00')->call('next')->set('name', 'Zeynep')->set('phone', '05321234567')->call('book')->passOtp()
        ->assertSet('step', 'done');

    app(CurrentTenant::class)->set($tenant);
    expect($raced)->toBeTrue()
        ->and(Customer::where('phone', '+905321234567')->count())->toBe(1)
        ->and(Appointment::sole()->booked_name)->toBe('Zeynep');
    Carbon::setTestNow();
});

it('uses the booking limits set by each tenant', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture(['booking_attempts_per_hour' => 2, 'booking_max_open_per_phone' => 1]);
    RateLimiter::clear("booking:{$tenant->id}:127.0.0.1");

    sheetFor($tenant, $offer)->set('time', '10:00')->call('next')->set('name', 'Aynı')->set('phone', '0532 555 55 55')->call('book')->passOtp()->assertSet('step', 'done');
    sheetFor($tenant, $offer)->set('time', '11:00')->call('next')->set('name', 'Aynı')->set('phone', '0532 555 55 55')->call('book')->passOtp()
        ->assertSee(__('booking.errors.phone_limit', ['max' => 1]));
    sheetFor($tenant, $offer)->set('time', '12:00')->call('next')->set('name', 'Başka')->set('phone', '0532 444 44 44')->call('book')->passOtp()
        ->assertSet('step', 'details')->assertSee(__('booking.errors.too_many'));
    Carbon::setTestNow();
});
