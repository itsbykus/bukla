<?php

use App\Enums\AppointmentStatus;
use App\Enums\PayoutStatus;
use App\Models\Order;
use App\Payments\ApproveDuePayouts;
use App\Payments\Fake\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\RefundOrder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('approves the payout a day after the appointment ends', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx); // ends 08:30 UTC

    Carbon::setTestNow('2027-01-05 07:30:00'); // 23 h after the end
    expect(app(ApproveDuePayouts::class)->handle())->toBe(0);

    Carbon::setTestNow('2027-01-05 09:31:00'); // 25 h after the end
    expect(app(ApproveDuePayouts::class)->handle())->toBe(1);

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->payout_status)->toBe(PayoutStatus::Approved)
        ->and($order->fresh()->payout_approved_at)->not->toBeNull());
    expect(app(PaymentGateway::class)->callsTo('approveItem')[0][0])->toBe($order->provider_transaction_id)
        ->and(collect(app(Schedule::class)->events())->map->description)->toContain('approve-due-payouts');
});

it('approves a no-show deposit', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);
    app(CurrentTenant::class)->run($fx[0], fn () => $order->appointment->update(['status' => AppointmentStatus::NoShow]));

    Carbon::setTestNow('2027-01-06 00:00:00');
    expect(app(ApproveDuePayouts::class)->handle())->toBe(1);
});

it('does not approve refunded or cancelled orders', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $refunded = paidOrder($fx);
    $cancelled = paidOrder($fx, '+905329998877', '2027-01-04 09:00:00');
    app(CurrentTenant::class)->run($fx[0], function () use ($refunded, $cancelled) {
        app(RefundOrder::class)->handle($refunded, null, 'tenant');
        $cancelled->appointment->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'tenant']);
    });

    Carbon::setTestNow('2027-01-06 00:00:00');
    expect(app(ApproveDuePayouts::class)->handle())->toBe(0);
});

it('approves what is left of a partly refunded order', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);
    app(CurrentTenant::class)->run($fx[0], fn () => app(RefundOrder::class)->handle($order, Money::of(10000, 'TRY'), 'tenant'));

    Carbon::setTestNow('2027-01-06 00:00:00');
    expect(app(ApproveDuePayouts::class)->handle())->toBe(1);
});

it('retries an approval that failed', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $order = paidOrder($fx);
    app(PaymentGateway::class)->failNext('approveItem');

    Carbon::setTestNow('2027-01-06 00:00:00');
    expect(app(ApproveDuePayouts::class)->handle())->toBe(0);
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->payout_status)->toBe(PayoutStatus::Held));

    expect(app(ApproveDuePayouts::class)->handle())->toBe(1);
});

it('sums awaiting and paid-out amounts per tenant', function () {
    $fx = paidFixture(['plan_code' => 'baslangic']); // 8% commission
    $approved = paidOrder($fx);
    $held = paidOrder($fx, '+905329998877', '2027-01-04 09:00:00');
    app(CurrentTenant::class)->run($fx[0], function () use ($approved, $held) {
        $approved->update(['payout_status' => PayoutStatus::Approved]);
        app(RefundOrder::class)->handle($held, Money::of(5000, 'TRY'), 'tenant'); // −₺50, −₺4 commission back

        expect(Order::query()->awaitingPayout()->get()->sum->tenantShareMinor())->toBe(41400 - 4600)
            ->and(Order::query()->paidOut()->get()->sum->tenantShareMinor())->toBe(41400);
    });
});

// Review I10
it('keeps approving other tenants when one order blows up', function () {
    $broken = paidFixture(['plan_code' => 'baslangic']);
    $brokenOrder = paidOrder($broken);
    $healthy = paidFixture(['plan_code' => 'baslangic']);
    $healthyOrder = paidOrder($healthy);
    $real = app(PaymentGateway::class);
    app()->instance(PaymentGateway::class, new class($real, $brokenOrder->provider_transaction_id) extends FakeGateway
    {
        public function __construct(private FakeGateway $inner, private string $bad) {}

        public function approveItem(string $transactionId): void
        {
            $transactionId === $this->bad ? throw new RuntimeException('boom') : $this->inner->approveItem($transactionId);
        }
    });

    Carbon::setTestNow('2027-01-06 00:00:00');
    expect(app(ApproveDuePayouts::class)->handle())->toBe(1);
    app(CurrentTenant::class)->run($healthy[0], fn () => expect($healthyOrder->fresh()->payout_status)->toBe(PayoutStatus::Approved));
});
