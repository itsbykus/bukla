<?php

use App\Booking\BookAppointment;
use App\Booking\CancelAppointment;
use App\Booking\CustomerData;
use App\Booking\RescheduleAppointment;
use App\Enums\LocationMode;
use App\Livewire\BookingSheet;
use App\Mail\DigitalDelivery;
use App\Messaging\CustomerMessageMail;
use App\Messaging\SendDueReminders;
use App\Models\Appointment;
use App\Models\CustomerMessage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Payments\PaymentGateway;
use App\Payments\ReleaseExpiredHolds;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\WhatsAppGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// paidFixture: now = Monday 2027-01-04 06:00 UTC (09.00 Istanbul).
beforeEach(fn () => Mail::fake());
afterEach(fn () => Carbon::setTestNow());

function connected(Tenant $tenant): void
{
    app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::factory()->create());
}

/** @return list<string> kinds of the messages sent so far, oldest first */
function sentKinds(Tenant $tenant): array
{
    return app(CurrentTenant::class)->run($tenant, fn () => CustomerMessage::query()->orderBy('id')->pluck('kind')->map->value->all());
}

function bookFree(Tenant $tenant, Offer $offer, string $utc): Appointment
{
    return app(CurrentTenant::class)->run($tenant, fn () => app(BookAppointment::class)->handle(
        $offer->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', '+905321234567', verified: true), LocationMode::InPerson,
    ));
}

it('confirms a booking from the sheet, a paid return and the panel once each', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    connected($tenant);

    bookFree($tenant, $offer, '2027-01-05 08:00:00');
    expect(sentKinds($tenant))->toBe(['confirmation']);

    $fx = paidFixture();
    connected($fx[0]);
    $pending = pendingOrder($fx);
    expect(sentKinds($fx[0]))->toBe([]); // a hold is not a booking yet
    app(WhatsAppGateway::class);
    app(PaymentGateway::class)->settle($pending->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $pending->provider_token]);
    $this->post('/webhooks/iyzico', ['token' => $pending->provider_token]);

    expect(sentKinds($fx[0]))->toBe(['confirmation']);
    $params = app(WhatsAppGateway::class)->callsTo('sendTemplate');
    expect(end($params)['bodyParams'])->toMatchArray([0 => 'Zeynep Kaya', 3 => '4 Ocak Pazartesi 11.00'])
        ->and(end($params)['bodyParams'][4])->toContain(tenantUrl($fx[0]->slug, '/randevularim?c='));
});

it('tells the customer about a reschedule and a cancellation', function () {
    $fx = paidFixture();
    connected($fx[0]);
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');

    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse('2027-01-07 09:00:00'));
        app(CancelAppointment::class)->handle($order->appointment->fresh(), 'customer');
    });

    expect(sentKinds($fx[0]))->toBe(['confirmation', 'rescheduled', 'cancelled']);
});

it('stays silent when a payment hold just expires', function () {
    $fx = paidFixture();
    connected($fx[0]);
    pendingOrder($fx);

    $this->travel(11)->minutes();
    app(ReleaseExpiredHolds::class)->handle();

    expect(sentKinds($fx[0]))->toBe([]);
});

it('sends each reminder once, and again after a reschedule', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    connected($tenant);
    $appointment = bookFree($tenant, $offer, '2027-01-05 06:00:00'); // exactly 24 hours ahead

    expect(app(SendDueReminders::class)->handle())->toBe(1)
        ->and(app(SendDueReminders::class)->handle())->toBe(0);

    app(CurrentTenant::class)->run($tenant, fn () => app(RescheduleAppointment::class)->handle($appointment->fresh(), CarbonImmutable::parse('2027-01-06 08:00:00')));
    Carbon::setTestNow('2027-01-05 08:00:00'); // 24 hours before the new time
    app(SendDueReminders::class)->handle();

    expect(array_count_values(sentKinds($tenant)))->toBe(['confirmation' => 1, 'reminder' => 2, 'rescheduled' => 1]);
});

it('skips reminders for cancelled appointments and tenants without reminders', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, , $offer] = bookingFixture();
    connected($tenant);
    $appointment = bookFree($tenant, $offer, '2027-01-05 06:00:00');
    app(CurrentTenant::class)->run($tenant, fn () => app(CancelAppointment::class)->handle($appointment->fresh(), 'tenant'));

    [$quiet, , $quietOffer] = bookingFixture(['reminder_hours' => []]);
    connected($quiet);
    bookFree($quiet, $quietOffer, '2027-01-05 06:00:00');

    expect(app(SendDueReminders::class)->handle())->toBe(0);
});

it('sends the file link on WhatsApp and the e-mail once', function () {
    Storage::fake(config('bukla.digital_disk'));
    $fx = paidFixture();
    connected($fx[0]);
    $offer = app(CurrentTenant::class)->run($fx[0], fn () => Offer::factory()->digital()->create());
    app(CurrentTenant::class)->clear();
    Livewire\Livewire::test(BookingSheet::class, ['tenantId' => $fx[0]->id])
        ->call('openFor', $offer->id)->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->set('email', 'z@example.com')
        ->call('book')->passOtp()->set('consent', true)->call('pay');
    $order = app(CurrentTenant::class)->run($fx[0], fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    $this->post('/odeme/donus', ['token' => $order->provider_token]);

    expect(sentKinds($fx[0]))->toBe(['digital']);
    Mail::assertQueued(DigitalDelivery::class, 1);
    Mail::assertNotSent(CustomerMessageMail::class);
    expect(end(app(WhatsAppGateway::class)->calls)[1]['bodyParams'][3])->toContain('/indir/'.$order->id);
});

it('keeps going when one tenant fails', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$broken, , $brokenOffer] = bookingFixture();
    bookFree($broken, $brokenOffer, '2027-01-05 06:00:00');
    DB::table('tenants')->where('id', $broken->id)->update(['timezone' => 'Mars/Base']); // throws when formatting
    [$tenant, , $offer] = bookingFixture();
    connected($tenant);
    bookFree($tenant, $offer, '2027-01-05 06:00:00');

    expect(app(SendDueReminders::class)->handle())->toBe(1);
});
