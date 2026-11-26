<?php

use App\Booking\BookAppointment;
use App\Booking\CancelAppointment;
use App\Booking\CancellationNotAllowed;
use App\Booking\CustomerData;
use App\Booking\RescheduleAppointment;
use App\Booking\SlotNotOffered;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\OrderStatus;
use App\Filament\Esnaf\Pages\EditPage;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Refund;
use App\Models\TenantProfile;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

// paidFixture: now = Monday 2027-01-04 06:00 UTC (09.00 Istanbul); cancel_notice_hours = 24.
afterEach(fn () => Carbon::setTestNow());

function cancelAs(array $fx, Appointment $appointment, string $by)
{
    return app(CurrentTenant::class)->run($fx[0], fn () => app(CancelAppointment::class)->handle($appointment->fresh(), $by));
}

function sessionBooking(array $fx, string $utc): Appointment
{
    $balance = ownedPackage($fx);

    return app(CurrentTenant::class)->run($fx[0], fn () => app(BookAppointment::class)->handle(
        $fx[2]->fresh(), null, CarbonImmutable::parse($utc), new CustomerData('Zeynep Kaya', '+905321234567', verified: true),
        LocationMode::InPerson, package: $balance->fresh(),
    ));
}

it('refunds fully and returns the session when cancelled in time', function () {
    $fx = packageFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00'); // 50 hours ahead

    $outcome = cancelAs($fx, $order->appointment, 'customer');

    expect($outcome->late)->toBeFalse()->and($outcome->refunded->amount)->toBe(45000);
    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
            ->and($order->appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($order->appointment->fresh()->cancellation_reason)->toBe('customer');
    });

    $appointment = sessionBooking($fx, '2027-01-06 10:00:00');
    $outcome = cancelAs($fx, $appointment, 'customer');
    expect($outcome->sessionReturned)->toBeTrue()
        ->and(app(CurrentTenant::class)->run($fx[0], fn () => $appointment->customerPackage->fresh()->sessions_used))->toBe(0);
});

it('cancels late without a refund', function () {
    $fx = packageFixture();
    $order = paidOrder($fx); // 2 hours ahead
    $appointment = sessionBooking($fx, '2027-01-04 10:00:00');

    $outcome = cancelAs($fx, $order->appointment, 'customer');
    $sessionOutcome = cancelAs($fx, $appointment, 'customer');

    expect($outcome->late)->toBeTrue()->and($outcome->refunded)->toBeNull()
        ->and($sessionOutcome->sessionReturned)->toBeFalse();
    app(CurrentTenant::class)->run($fx[0], function () use ($order, $appointment) {
        expect($order->appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and(Refund::count())->toBe(0)
            ->and($appointment->customerPackage->fresh()->sessions_used)->toBe(1);
    });
});

it('always refunds when the tenant cancels', function () {
    $fx = paidFixture();
    $order = paidOrder($fx); // 2 hours ahead, past the customer's deadline

    $outcome = cancelAs($fx, $order->appointment, 'tenant');

    expect($outcome->late)->toBeFalse()->and($outcome->refunded->amount)->toBe(45000);
});

it('keeps the appointment when the refund fails', function () {
    $fx = packageFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    app(PaymentGateway::class)->failNext('refundItem');

    expect(fn () => cancelAs($fx, $order->appointment, 'customer'))->toThrow(PaymentProviderError::class);

    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        expect($order->appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed)
            ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
    });
});

it('does not fail on a second cancel click', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    cancelAs($fx, $order->appointment, 'tenant');

    try {
        cancelAs($fx, $order->appointment, 'tenant');
        $this->fail('A second cancel should be refused.');
    } catch (CancellationNotAllowed $e) {
        expect($e->reason)->toBe('status');
    }
    expect(app(CurrentTenant::class)->run($fx[0], fn () => Refund::count()))->toBe(1);
});

it('cancels from the panel through the shared action', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    actAsEsnafFor($fx[0]);

    livewire(ListAppointments::class)->callTableAction('cancel', $order->appointment);

    expect($order->appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($order->appointment->fresh()->cancellation_reason)->toBe('tenant')
        ->and($order->fresh()->status)->toBe(OrderStatus::Refunded);
});

it('moves the appointment and counts it', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');

    $moved = app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse('2027-01-07 09:00:00')));

    expect($moved->starts_at->equalTo(CarbonImmutable::parse('2027-01-07 09:00:00')))->toBeTrue()
        ->and($moved->ends_at->equalTo(CarbonImmutable::parse('2027-01-07 09:30:00')))->toBeTrue()
        ->and($moved->reschedule_count)->toBe(1)
        ->and($moved->status)->toBe(AppointmentStatus::Confirmed)
        ->and(app(CurrentTenant::class)->run($fx[0], fn () => $order->fresh()->appointment_id))->toBe($moved->id);
});

it('moves an appointment to a time that overlaps its own current slot', function () {
    $fx = paidFixture();
    app(CurrentTenant::class)->run($fx[0], fn () => $fx[2]->update(['duration_minutes' => 60]));
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00'); // 11.00–12.00 Istanbul

    $moved = app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse('2027-01-06 08:30:00')));

    expect($moved->starts_at->setTimezone('Europe/Istanbul')->format('H:i'))->toBe('11:30')
        ->and($moved->reschedule_count)->toBe(1);
});

// Faz 11 final review: "moving" to the same time would only use up a reschedule.
it('refuses a reschedule to the time it already has', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');

    expect(fn () => app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse('2027-01-06 08:00:00'))))
        ->toThrow(SlotNotOffered::class);
    expect(app(CurrentTenant::class)->run($fx[0], fn () => $order->appointment->fresh()->reschedule_count))->toBe(0);
});

it('still refuses a time that overlaps another appointment while ignoring its own', function () {
    $fx = paidFixture();
    app(CurrentTenant::class)->run($fx[0], fn () => $fx[2]->update(['duration_minutes' => 60]));
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    paidOrder($fx, '+905329990000', '2027-01-06 09:00:00');

    expect(fn () => app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse('2027-01-06 08:30:00'))))
        ->toThrow(SlotNotOffered::class);
});

it('refuses a reschedule past the limit or the deadline', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    $reschedule = fn (string $utc) => app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse($utc)));

    $reschedule('2027-01-07 09:00:00');
    expect(fn () => $reschedule('2027-01-08 09:00:00'))->toThrow(fn (CancellationNotAllowed $e) => expect($e->reason)->toBe('reschedule_limit'));

    $late = paidOrder($fx, '+905329990000', '2027-01-04 10:00:00'); // 4 hours ahead
    expect(fn () => app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($late->appointment->fresh(), CarbonImmutable::parse('2027-01-07 12:00:00'))))
        ->toThrow(fn (CancellationNotAllowed $e) => expect($e->reason)->toBe('too_late'));
});

it('refuses a reschedule onto a taken time', function () {
    $fx = paidFixture();
    $order = paidOrder($fx, utc: '2027-01-06 08:00:00');
    paidOrder($fx, '+905329990000', '2027-01-07 09:00:00');
    $move = fn (string $utc) => app(CurrentTenant::class)->run($fx[0], fn () => app(RescheduleAppointment::class)->handle($order->appointment->fresh(), CarbonImmutable::parse($utc)));

    expect(fn () => $move('2027-01-07 09:00:00'))->toThrow(SlotNotOffered::class)
        ->and(fn () => $move('2027-01-10 09:00:00'))->toThrow(SlotNotOffered::class); // Sunday: closed
    expect(app(CurrentTenant::class)->run($fx[0], fn () => $order->appointment->fresh()->reschedule_count))->toBe(0);
});

it('saves the cancellation rules from the page settings', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    TenantProfile::create(['headline' => 'Dyt. Ayşe']);

    livewire(EditPage::class)
        ->assertSchemaStateSet(['cancel_notice_hours' => 24, 'reschedule_max' => 1])
        ->fillForm(['cancel_notice_hours' => 12, 'reschedule_max' => 0])->call('save')->assertHasNoFormErrors();

    expect($tenant->fresh()->only('cancel_notice_hours', 'reschedule_max'))->toBe(['cancel_notice_hours' => 12, 'reschedule_max' => 0]);
});
