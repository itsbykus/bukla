<?php

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Livewire\BookingSheet;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\Order;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

function bookWithPackage(array $fx, $balance, string $utc, string $phone = '+905321234567'): Appointment
{
    return app(CurrentTenant::class)->run($fx[0], fn () => app(BookAppointment::class)->handle(
        $fx[2]->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', $phone, verified: true),
        LocationMode::InPerson, package: $balance->fresh(),
    ));
}

it('books a paid service from the package without payment', function () {
    $fx = packageFixture();
    $balance = ownedPackage($fx);

    $sheet = Livewire::test(BookingSheet::class, ['tenantId' => $fx[0]->id])
        ->call('openFor', $fx[2]->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'use_package')->assertSee(__('booking.package.use', ['left' => 5]));
    $sheet->call('usePackage')->assertSet('step', 'done');

    app(CurrentTenant::class)->run($fx[0], function () use ($balance) {
        $appointment = Appointment::sole();
        expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
            ->and($appointment->customer_package_id)->toBe($balance->id)
            ->and($appointment->hold_expires_at)->toBeNull()
            ->and($balance->fresh()->sessions_used)->toBe(1)
            ->and(Order::query()->whereNotNull('appointment_id')->count())->toBe(0);
    });
});

it('lets the customer pay normally instead of using the package', function () {
    $fx = packageFixture();
    ownedPackage($fx);

    Livewire::test(BookingSheet::class, ['tenantId' => $fx[0]->id])
        ->call('openFor', $fx[2]->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->call('skipPackage')->assertSet('step', 'consent');
});

it('offers the package only for covered services and before it expires', function () {
    $fx = packageFixture();
    $other = app(CurrentTenant::class)->run($fx[0], function () use ($fx) {
        $offer = Offer::factory()->create(['name' => 'Başka hizmet']);
        $offer->staffMembers()->attach($fx[1]);

        return $offer;
    });
    $balance = ownedPackage($fx);

    expect(fn () => bookWithPackage([$fx[0], $fx[1], $other], $balance, '2027-01-04 08:00:00'))
        ->toThrow(SlotNotOffered::class);

    app(CurrentTenant::class)->run($fx[0], fn () => $balance->update(['expires_at' => now()->subMinute()]));
    expect(fn () => bookWithPackage($fx, $balance, '2027-01-04 08:00:00'))->toThrow(SlotNotOffered::class);

    // The sheet does not offer an expired package: straight to the consent step.
    Livewire::test(BookingSheet::class, ['tenantId' => $fx[0]->id])
        ->call('openFor', $fx[2]->id)->set('time', '10:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'consent');
});

it('never spends more sessions than the package has', function () {
    $fx = packageFixture();
    $balance = ownedPackage($fx, attributes: ['sessions_used' => 4]);

    bookWithPackage($fx, $balance, '2027-01-04 08:00:00');
    try {
        bookWithPackage($fx, $balance, '2027-01-04 09:00:00');
        $this->fail('The second booking should have been refused.');
    } catch (SlotNotOffered $e) {
        expect($e->reason)->toBe(SlotNotOffered::PACKAGE);
    }

    app(CurrentTenant::class)->run($fx[0], function () use ($balance) {
        expect($balance->fresh()->sessions_used)->toBe(5)->and(Appointment::count())->toBe(1);
        expect(fn () => DB::transaction(fn () => $balance->fresh()->update(['sessions_used' => 6])))->toThrow(QueryException::class);
    });
});

it('refuses another customer\'s package', function () {
    $fx = packageFixture();
    $balance = ownedPackage($fx, '+905329998877');

    expect(fn () => bookWithPackage($fx, $balance, '2027-01-04 08:00:00', '+905321234567'))->toThrow(SlotNotOffered::class);
    expect(app(CurrentTenant::class)->run($fx[0], fn () => $balance->fresh()->sessions_used))->toBe(0);
});

it('shows the package use in the appointments table', function () {
    $fx = packageFixture();
    $balance = ownedPackage($fx);
    bookWithPackage($fx, $balance, '2027-01-04 08:00:00');
    actAsEsnafFor($fx[0]);

    livewire(ListAppointments::class)->assertSee(__('appointments.payment.package', ['used' => 1, 'total' => 5]));
});

// Review 2: the package must still be valid on the appointment's day, not only today.
it('refuses a package that expires before the appointment', function () {
    $fx = packageFixture();
    $balance = ownedPackage($fx, attributes: ['expires_at' => '2027-01-05 21:00:00']); // ends Tuesday night

    expect(fn () => bookWithPackage($fx, $balance, '2027-01-06 08:00:00'))->toThrow(SlotNotOffered::class); // Wednesday
    bookWithPackage($fx, $balance, '2027-01-05 08:00:00'); // Tuesday: fine

    // The sheet does not offer it for a Wednesday time either.
    Livewire::test(BookingSheet::class, ['tenantId' => $fx[0]->id])
        ->call('openFor', $fx[2]->id)->set('date', '2027-01-06')->set('time', '11:00')->call('next')
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'consent');
});
