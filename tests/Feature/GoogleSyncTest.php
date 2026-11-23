<?php

use App\Booking\AvailabilityService;
use App\Booking\BookAppointment;
use App\Booking\CancelAppointment;
use App\Booking\CustomerData;
use App\Booking\RescheduleAppointment;
use App\Enums\LocationMode;
use App\Filament\Esnaf\Pages\GoogleCalendarSettings;
use App\Google\FakeGoogleCalendar;
use App\Google\GoogleCalendar;
use App\Google\SyncBusyBlocks;
use App\Models\Appointment;
use App\Models\ExternalBusyBlock;
use App\Models\GoogleConnection;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

/** bookingFixture at Monday 2027-01-04 09.00 Istanbul, its staff member connected to the fake Google calendar. */
function googleFixture(): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, $staff, $offer] = bookingFixture();
    $connection = app(CurrentTenant::class)->run($tenant, fn () => GoogleConnection::create([
        'staff_member_id' => $staff->id, 'google_email' => FakeGoogleCalendar::EMAIL, 'refresh_token' => 'fake-refresh-1', 'status' => 'connected',
    ]));

    return [$tenant, $staff, $offer, $connection, app(GoogleCalendar::class)];
}

/** @return list<string> "H.i" slots for Tuesday 5 January, Istanbul */
function tuesdaySlots(Tenant $tenant, Offer $offer, StaffMember $staff): array
{
    return app(CurrentTenant::class)->run($tenant, fn () => array_map(
        fn ($slot) => $slot->start->setTimezone('Europe/Istanbul')->format('H.i'),
        app(AvailabilityService::class)->slots($offer->fresh(), CarbonImmutable::parse('2027-01-05'), $staff->fresh()),
    ));
}

function bookTuesday(Tenant $tenant, Offer $offer, string $utc, LocationMode $location = LocationMode::InPerson): Appointment
{
    return app(CurrentTenant::class)->run($tenant, fn () => app(BookAppointment::class)->handle(
        $offer->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', '+905321234567', verified: true), $location,
    ));
}

it('removes Google busy times from the offered slots', function () {
    [$tenant, $staff, $offer, $connection, $google] = googleFixture();
    $google->busy = [[CarbonImmutable::parse('2027-01-05 11:00:00'), CarbonImmutable::parse('2027-01-05 12:00:00')]]; // 14.00–15.00 Istanbul

    app(CurrentTenant::class)->run($tenant, fn () => app(SyncBusyBlocks::class)->handle($connection));

    $slots = tuesdaySlots($tenant, $offer, $staff);
    expect($slots)->not->toContain('14.00')->not->toContain('14.30')->toContain('13.30')->toContain('15.00')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh()->last_synced_at))->not->toBeNull();

    // The next sync replaces the blocks: the time is free again.
    $google->busy = [];
    app(CurrentTenant::class)->run($tenant, fn () => app(SyncBusyBlocks::class)->handle($connection));
    expect(tuesdaySlots($tenant, $offer, $staff))->toContain('14.00');
});

it('writes, moves and deletes the calendar event with the appointment', function () {
    [$tenant, , $offer, , $google] = googleFixture();

    $appointment = bookTuesday($tenant, $offer, '2027-01-05 08:00:00');
    $eventId = app(CurrentTenant::class)->run($tenant, fn () => $appointment->fresh()->google_event_id);
    expect($eventId)->not->toBeNull()
        ->and($google->events[$eventId]['summary'])->toBe('Zeynep Kaya · '.$offer->name)
        ->and($google->events[$eventId]['start']->toDateTimeString())->toBe('2027-01-05 08:00:00');

    app(CurrentTenant::class)->run($tenant, fn () => app(RescheduleAppointment::class)->handle($appointment->fresh(), CarbonImmutable::parse('2027-01-05 13:00', 'Europe/Istanbul')));
    expect(array_keys($google->events))->toBe([$eventId])
        ->and($google->events[$eventId]['start']->toDateTimeString())->toBe('2027-01-05 10:00:00');

    app(CurrentTenant::class)->run($tenant, fn () => app(CancelAppointment::class)->handle($appointment->fresh(), 'tenant'));
    expect($google->events)->toBe([]);
});

it('opens a Meet link for an online appointment', function () {
    [$tenant, , $offer] = googleFixture();
    app(CurrentTenant::class)->run($tenant, fn () => $offer->update(['location_mode' => 'both']));

    $online = bookTuesday($tenant, $offer, '2027-01-05 08:00:00', LocationMode::Online);
    $inPerson = bookTuesday($tenant, $offer, '2027-01-05 10:00:00');

    app(CurrentTenant::class)->run($tenant, function () use ($online, $inPerson) {
        expect($online->fresh()->meetingUrl())->toStartWith('https://meet.google.com/')
            ->and($inPerson->fresh()->meetingUrl())->toBeNull();
    });
});

it('uses the fixed meeting link when Google is not connected', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    app(CurrentTenant::class)->run($tenant, function () use ($offer) {
        TenantProfile::query()->firstOrCreate([], ['headline' => 'x'])->update(['meeting_url' => 'https://zoom.us/j/123']);
        $offer->update(['location_mode' => 'online']);
    });

    $appointment = bookTuesday($tenant, $offer, '2027-01-05 08:00:00', LocationMode::Online);

    expect(app(CurrentTenant::class)->run($tenant, fn () => $appointment->fresh()->meetingUrl()))->toBe('https://zoom.us/j/123');
});

it('drops busy blocks and marks the connection when Google refuses the token', function () {
    [$tenant, $staff, $offer, $connection, $google] = googleFixture();
    $google->busy = [[CarbonImmutable::parse('2027-01-05 11:00:00'), CarbonImmutable::parse('2027-01-05 12:00:00')]];
    app(CurrentTenant::class)->run($tenant, fn () => app(SyncBusyBlocks::class)->handle($connection));
    $google->revoked = true;

    app(CurrentTenant::class)->run($tenant, fn () => app(SyncBusyBlocks::class)->handle($connection->fresh()));

    expect(app(CurrentTenant::class)->run($tenant, fn () => [$connection->fresh()->status, ExternalBusyBlock::count()]))->toBe(['disconnected', 0])
        ->and(tuesdaySlots($tenant, $offer, $staff))->toContain('14.00');

    // Booking still works; writing the event fails quietly.
    $appointment = bookTuesday($tenant, $offer, '2027-01-05 08:00:00');
    expect($appointment->status->value)->toBe('confirmed');

    actAsEsnafFor($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $staff->update(['user_id' => auth()->id()]));
    $this->get(GoogleCalendarSettings::getUrl(tenant: $tenant))->assertOk()->assertSee(__('google.status.disconnected'));
});

it('syncs every connected calendar on schedule', function () {
    [$tenant, , , $connection, $google] = googleFixture();
    $google->busy = [[CarbonImmutable::parse('2027-01-05 11:00:00'), CarbonImmutable::parse('2027-01-05 12:00:00')]];

    expect(app(SyncBusyBlocks::class)->all())->toBe(1)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => ExternalBusyBlock::count()))->toBe(1);
});

it('forgets busy blocks and event links when the calendar is disconnected', function () {
    [$tenant, , $offer, $connection, $google] = googleFixture();
    $google->busy = [[CarbonImmutable::parse('2027-01-05 11:00:00'), CarbonImmutable::parse('2027-01-05 12:00:00')]];
    app(CurrentTenant::class)->run($tenant, fn () => app(SyncBusyBlocks::class)->handle($connection));
    $appointment = bookTuesday($tenant, $offer, '2027-01-05 08:00:00');

    app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh()->delete());

    app(CurrentTenant::class)->run($tenant, function () use ($appointment) {
        expect(ExternalBusyBlock::count())->toBe(0)->and($appointment->fresh()->google_event_id)->toBeNull();
    });
});
