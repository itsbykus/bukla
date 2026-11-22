<?php

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Filament\Esnaf\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Refund;
use App\Payments\PaymentGateway;
use App\Payments\RefundOrder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

it('refunds the commission in proportion', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);

    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        $first = app(RefundOrder::class)->handle($order, Money::of(22500, 'TRY'), 'tenant');
        expect($first->commission_minor)->toBe(1800)
            ->and($order->fresh()->status)->toBe(OrderStatus::PartiallyRefunded)
            ->and($order->fresh()->refunded_minor)->toBe(22500);

        $rest = app(RefundOrder::class)->handle($order->fresh(), null, 'tenant');
        expect($rest->amount_minor)->toBe(22500)
            ->and($rest->commission_minor)->toBe(1800)
            ->and(Refund::sum('commission_minor'))->toEqual(3600)
            ->and($order->fresh()->status)->toBe(OrderStatus::Refunded)
            ->and($order->fresh()->payout_status)->toBe(PayoutStatus::Refunded);
    });

    [$transactionId, $amount] = app(PaymentGateway::class)->callsTo('refundItem')[0];
    expect($transactionId)->toBe($order->provider_transaction_id)->and($amount->amount)->toBe(22500);
});

it('gives back the last kuruş of commission on the final refund', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);

    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        foreach ([10001, 10001, 10001] as $part) {
            app(RefundOrder::class)->handle($order->fresh(), Money::of($part, 'TRY'), 'tenant');
        }
        app(RefundOrder::class)->handle($order->fresh(), null, 'tenant');

        expect(Refund::sum('commission_minor'))->toEqual($order->commission_minor)
            ->and(Refund::sum('amount_minor'))->toEqual($order->amount_minor);
    });
});

it('never refunds more than what is left', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);

    app(CurrentTenant::class)->run($fx[0], fn () => app(RefundOrder::class)->handle($order, Money::of(45001, 'TRY'), 'tenant'));
})->throws(InvalidArgumentException::class);

it('cancels a paid appointment with a full refund from the panel', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);
    actAsEsnafFor($fx[0]);
    $appointment = Appointment::sole();

    livewire(ListAppointments::class)
        ->assertActionExists(TestAction::make('cancel')->table($appointment), fn ($action) => str_contains((string) $action->getModalDescription(), '₺450'))
        ->callAction(TestAction::make('cancel')->table($appointment));

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->fresh()->cancellation_reason)->toBe('tenant')
        ->and($order->fresh()->status)->toBe(OrderStatus::Refunded);
});

it('keeps the appointment when the refund fails', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);
    actAsEsnafFor($fx[0]);
    app(PaymentGateway::class)->failNext('refundItem', 'R1');
    $appointment = Appointment::sole();

    livewire(ListAppointments::class)->callAction(TestAction::make('cancel')->table($appointment))
        ->assertNotified(__('appointments.refund_failed', ['message' => 'Fake provider refused refundItem']));

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Refund::count())->toBe(0)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('cancels an unpaid appointment without touching payments', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, $staff, $offer, $customer] = bookingFixture();
    actAsEsnafFor($tenant);
    $appointment = Appointment::factory()->create([
        'staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
        'starts_at' => '2027-01-04 08:00:00', 'ends_at' => '2027-01-04 08:30:00', 'blocked_until' => '2027-01-04 08:30:00',
    ]);

    livewire(ListAppointments::class)->callAction(TestAction::make('cancel')->table($appointment));

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(app(PaymentGateway::class)->callsTo('refundItem'))->toBe([]);
});

it('shows how each appointment is paid', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    paidOrder($fx);
    actAsEsnafFor($fx[0]);

    livewire(ListAppointments::class)->assertSee(__('appointments.payment.paid', ['amount' => '₺450']));
});
