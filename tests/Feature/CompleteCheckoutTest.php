<?php

use App\Enums\AppointmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\PaymentGateway;
use App\Payments\ReconcilePendingOrders;
use App\Payments\ReleaseExpiredHolds;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

function complete(array $fx, Order $order, bool $final = true): Order
{
    return app(CurrentTenant::class)->run($fx[0], fn () => app(CompleteCheckout::class)->handle($order->fresh(), $final));
}

function gateway(): PaymentGateway
{
    return app(PaymentGateway::class);
}

it('confirms the appointment when the payment succeeds', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: true);

    $order = complete($fx, $order);

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->provider_payment_id)->toBe("pay-{$order->provider_token}")
        ->and($order->provider_transaction_id)->toBe("trx-{$order->provider_token}")
        ->and($order->provider_fee_minor)->toBe(1346)
        ->and($order->payout_status)->toBe(PayoutStatus::Held);
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($order->appointment->hold_expires_at)->toBeNull());
});

it('marks the order failed and frees the time when the card is declined', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: false);

    $order = complete($fx, $order);

    expect($order->status)->toBe(OrderStatus::Failed)->and($order->failure_reason)->toBe('Kart reddedildi');
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->appointment->status)->toBe(AppointmentStatus::Cancelled));
});

it('completes an order only once', function () {
    $fx = paidFixture(['slug' => 'tekdefa']);
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: true);

    $this->post('/odeme/donus', ['token' => $order->provider_token])->assertRedirect();
    $paidAt = app(CurrentTenant::class)->run($fx[0], fn () => $order->fresh()->paid_at);
    Carbon::setTestNow('2027-01-04 06:03:00');
    $this->post('/odeme/donus', ['token' => $order->provider_token])->assertRedirect();
    $this->postJson('/webhooks/iyzico', ['token' => $order->provider_token, 'iyziEventType' => 'CHECKOUT_FORM_AUTH', 'status' => 'SUCCESS'])->assertOk();
    app(ReconcilePendingOrders::class)->handle();

    expect(gateway()->callsTo('fetchCheckout'))->toHaveCount(1);
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->paid_at->equalTo($paidAt))->toBeTrue()
        ->and(Order::count())->toBe(1));
});

it('refuses a payment whose amount or basket does not match', function (array $settle) {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    gateway()->settle(...[$order->provider_token, ...$settle, 'paid' => true]);

    $order = complete($fx, $order);

    expect($order->status)->toBe(OrderStatus::Refunded)
        ->and($order->failure_reason)->toBe('mismatch')
        ->and($order->payout_status)->toBe(PayoutStatus::Refunded)
        ->and(gateway()->callsTo('refundItem'))->toHaveCount(1);
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->appointment->status)->toBe(AppointmentStatus::Cancelled));
})->with([
    'amount' => [['paidAmount' => Money::of(100, 'TRY')]],
    'basket' => [['basketId' => '01OTHERORDER']],
]);

it('confirms a late payment while the time is still free', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    Carbon::setTestNow('2027-01-04 06:15:00');
    app(ReleaseExpiredHolds::class)->handle();
    gateway()->settle($order->provider_token, paid: true);

    $order = complete($fx, $order);

    expect($order->status)->toBe(OrderStatus::Paid);
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($order->appointment->cancellation_reason)->toBeNull());
});

it('refunds a late payment when the time was taken', function () {
    $fx = paidFixture(['slug' => 'gecodeme']);
    $order = pendingOrder($fx);
    Carbon::setTestNow('2027-01-04 06:15:00');
    pendingOrder($fx, '+905329998877'); // releases the expired hold and takes the same time
    gateway()->settle($order->provider_token, paid: true);

    $this->post('/odeme/donus', ['token' => $order->provider_token])
        ->assertRedirect(tenantUrl('gecodeme', "?odeme={$order->id}"));

    app(CurrentTenant::class)->run($fx[0], function () use ($order) {
        $order = $order->fresh();
        expect($order->status)->toBe(OrderStatus::Refunded)
            ->and($order->failure_reason)->toBe('slot_lost')
            ->and($order->refunded_minor)->toBe(45000)
            ->and($order->refunds()->sole()->commission_minor)->toBe($order->commission_minor)
            ->and($order->appointment->cancellation_reason)->toBe('slot_lost');
    });
    $this->get(tenantUrl('gecodeme', "/?odeme={$order->id}"))->assertSee(__('booking.result.slot_lost'));
});

it('keeps a fraud review pending and settles it on reconcile', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: true, fraudStatus: 0);

    expect(complete($fx, $order)->status)->toBe(OrderStatus::Pending);

    gateway()->settle($order->provider_token, paid: true);
    app(ReconcilePendingOrders::class)->handle();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Paid));
});

it('does not fail an order while the customer is still paying', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);

    app(ReconcilePendingOrders::class)->handle(); // nothing settled yet: the form is still open

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->appointment->status)->toBe(AppointmentStatus::PendingPayment));
});

it('shows the result in the sheet after the return', function () {
    $fx = paidFixture(['slug' => 'sonuc']);
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: true);

    $this->post('/odeme/donus', ['token' => $order->provider_token])
        ->assertStatus(303)->assertRedirect(tenantUrl('sonuc', "?odeme={$order->id}"));

    $this->get(tenantUrl('sonuc', "/?odeme={$order->id}"))->assertOk()->assertSee(__('booking.result.paid'));
});

it('settles the fake payment page from its own buttons', function () {
    $fx = paidFixture(['slug' => 'sahte']);
    $order = pendingOrder($fx);

    $this->post('/odeme/donus', ['token' => $order->provider_token, 'outcome' => 'declined'])->assertRedirect();
    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Failed));
});

it('never shows another tenant\'s order on the result page', function () {
    $fx = paidFixture(['slug' => 'birinci']);
    paidFixture(['slug' => 'ikinci']);
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: true);
    complete($fx, $order);

    $this->get(tenantUrl('ikinci', "/?odeme={$order->id}"))->assertOk()->assertDontSee(__('booking.result.paid'));
    $this->get(tenantUrl('birinci', '/?odeme=not-a-ulid'))->assertOk()->assertDontSee(__('booking.result.paid'));
});

it('redirects an unknown token home without an error', function () {
    $this->post('/odeme/donus', ['token' => 'yok-boyle-bir-token'])->assertRedirect('/');
    $this->post('/odeme/donus')->assertRedirect('/');
});

it('expires pending orders after the reconcile window', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);

    Carbon::setTestNow('2027-01-04 07:01:00');
    app(ReconcilePendingOrders::class)->handle();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Expired)
        ->and($order->fresh()->appointment->status)->toBe(AppointmentStatus::Cancelled));
});

// Review I3
it('shows "checking" instead of an error when the provider does not answer on return', function () {
    $fx = paidFixture(['slug' => 'yavas']);
    $order = pendingOrder($fx);
    gateway()->failNext('fetchCheckout', 'timeout', retryable: true);

    $this->post('/odeme/donus', ['token' => $order->provider_token])->assertRedirect(tenantUrl('yavas', "?odeme={$order->id}"));

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Pending));
    $this->get(tenantUrl('yavas', "/?odeme={$order->id}"))->assertSee(__('booking.result.pending'));
});

// Review I5
it('never fails an order from a webhook', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);

    $this->postJson('/webhooks/iyzico', ['token' => $order->provider_token, 'iyziEventType' => 'CHECKOUT_FORM_AUTH', 'status' => 'FAILURE'])->assertOk();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->appointment->status)->toBe(AppointmentStatus::PendingPayment));
});

it('still confirms a payment that arrives for a failed order', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    gateway()->settle($order->provider_token, paid: false);
    expect(complete($fx, $order)->status)->toBe(OrderStatus::Failed);

    gateway()->settle($order->provider_token, paid: true); // the customer tried again in the same form
    app(ReconcilePendingOrders::class)->handle();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->appointment->status)->toBe(AppointmentStatus::Confirmed));
});

// Review I8
it('keeps a refund the provider refused as pending and retries it', function () {
    $fx = paidFixture(['slug' => 'iadebekliyor']);
    $order = pendingOrder($fx);
    Carbon::setTestNow('2027-01-04 06:15:00');
    pendingOrder($fx, '+905329998877');
    gateway()->settle($order->provider_token, paid: true);
    gateway()->failNext('refundItem');

    $this->post('/odeme/donus', ['token' => $order->provider_token]);

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::RefundPending)
        ->and($order->fresh()->refund_due_minor)->toBe(45000)
        ->and($order->fresh()->refunds()->count())->toBe(0));
    $this->get(tenantUrl('iadebekliyor', "/?odeme={$order->id}"))->assertSee(__('booking.result.refund_pending'));

    app(ReconcilePendingOrders::class)->handle();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($order->fresh()->refunds()->sole()->provider_reference)->not->toBeNull());
});
