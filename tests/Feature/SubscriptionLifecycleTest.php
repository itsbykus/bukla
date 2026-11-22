<?php

use App\Billing\EnforceSubscriptions;
use App\Billing\SyncPlanPrices;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\PlanPrice;
use App\Models\StaffMember;
use App\Models\Subscription;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

/** An active Standart monthly subscription renewing on 2027-02-04. */
function activeSubscription(array $override = []): array
{
    Carbon::setTestNow('2027-01-04 06:00:00');
    $fx = bookingFixture(['plan_code' => 'standart']);
    app(SyncPlanPrices::class)->handle();
    $price = PlanPrice::where(['plan_code' => 'standart', 'interval' => 'monthly', 'is_current' => true])->sole();

    $subscription = app(CurrentTenant::class)->run($fx[0], fn () => Subscription::create($override + [
        'plan_code' => 'standart', 'interval' => 'monthly', 'plan_price_id' => $price->id, 'status' => 'active', 'provider' => 'fake',
        'provider_subscription_ref' => 'sub-1', 'provider_customer_ref' => 'cus-1', 'current_period_end' => '2027-02-04 06:00:00',
    ]));

    return [$fx[0], $subscription];
}

function subEvent(string $type, string $order = 'ord-1', string $ref = 'sub-1'): array
{
    return [
        'orderReferenceCode' => $order, 'customerReferenceCode' => 'cus-1', 'subscriptionReferenceCode' => $ref,
        'iyziReferenceCode' => 'x', 'iyziEventType' => "subscription.order.{$type}", 'iyziEventTime' => 1,
    ];
}

function freshSub(array $pair): Subscription
{
    return app(CurrentTenant::class)->run($pair[0], fn () => $pair[1]->fresh());
}

it('extends the period on a renewal event once', function () {
    $pair = activeSubscription();
    Carbon::setTestNow('2027-02-04 06:05:00');

    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-2'))->assertOk();
    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-2'))->assertOk();

    expect(freshSub($pair)->current_period_end->toDateString())->toBe('2027-03-04');
});

it('does not double the first period when the first charge is reported', function () {
    $pair = activeSubscription();
    Carbon::setTestNow('2027-01-04 06:01:00');

    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-first'))->assertOk();

    expect(freshSub($pair)->current_period_end->toDateString())->toBe('2027-02-04');
});

it('marks the subscription past due on a failed renewal', function () {
    $pair = activeSubscription();
    Carbon::setTestNow('2027-02-04 06:05:00');
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID'); // the provider confirms: ref sub-1 is unpaid

    $this->postJson('/webhooks/iyzico', subEvent('failure', 'ord-2'))->assertOk();

    $s = freshSub($pair);
    expect($s->status)->toBe(SubscriptionStatus::PastDue)
        ->and($s->past_due_since->toDateTimeString())->toBe('2027-02-04 06:05:00')
        ->and($s->last_failed_order_ref)->toBe('ord-2');
});

it('retries a past due payment once a day', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID'); // the provider still has it unpaid

    Carbon::setTestNow('2027-02-05 05:00:00'); // 23 h
    app(EnforceSubscriptions::class)->handle();
    expect(app(SubscriptionGateway::class)->callsTo('retryPayment'))->toBe([]);

    Carbon::setTestNow('2027-02-05 07:00:00'); // 25 h
    app(EnforceSubscriptions::class)->handle();
    expect(app(SubscriptionGateway::class)->callsTo('retryPayment'))->toBe([['ord-2']])
        ->and(freshSub($pair)->last_retry_at->toDateTimeString())->toBe('2027-02-05 07:00:00')
        ->and(collect(app(Schedule::class)->events())->map->description)->toContain('enforce-subscriptions');
});

it('stays active when a retry succeeds', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    Carbon::setTestNow('2027-02-06 07:00:00');

    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-3'))->assertOk();
    Carbon::setTestNow('2027-02-12 07:00:00'); // past the grace period
    app(EnforceSubscriptions::class)->handle();

    $s = freshSub($pair);
    expect($s->status)->toBe(SubscriptionStatus::Active)
        ->and($s->past_due_since)->toBeNull()
        ->and($pair[0]->fresh()->plan_code)->toBe('standart');
});

it('downgrades after the grace period without deleting data', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID'); // the provider still has it unpaid
    $counts = fn () => app(CurrentTenant::class)->run($pair[0], fn () => [StaffMember::count(), Offer::count(), Appointment::count()]);
    $before = $counts();

    Carbon::setTestNow('2027-02-10 07:00:00'); // 6 days
    app(EnforceSubscriptions::class)->handle();
    expect($pair[0]->fresh()->plan_code)->toBe('standart');

    Carbon::setTestNow('2027-02-11 07:00:00'); // 7 days
    app(EnforceSubscriptions::class)->handle();

    expect($pair[0]->fresh()->plan_code)->toBe('baslangic')
        ->and(freshSub($pair)->status)->toBe(SubscriptionStatus::Expired)
        ->and(app(SubscriptionGateway::class)->callsTo('cancelSubscription'))->toBe([['sub-1']])
        ->and($counts())->toBe($before);
});

it('downgrades a cancelled subscription when its period ends', function () {
    $pair = activeSubscription(['status' => 'cancelled', 'cancel_at_period_end' => true]);

    Carbon::setTestNow('2027-02-03 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect($pair[0]->fresh()->plan_code)->toBe('standart');

    Carbon::setTestNow('2027-02-04 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect($pair[0]->fresh()->plan_code)->toBe('baslangic')->and(freshSub($pair)->status)->toBe(SubscriptionStatus::Expired);
});

it('accepts subscription webhooks with a valid signature', function () {
    config(['payments.iyzico.secret_key' => 'gizli', 'payments.iyzico.merchant_id' => 'm-1', 'payments.iyzico.webhook_signature_required' => true]);
    activeSubscription();
    $p = subEvent('success', 'ord-2');
    $sig = hash_hmac('sha256', 'm-1gizli'.$p['iyziEventType'].$p['subscriptionReferenceCode'].$p['orderReferenceCode'].$p['customerReferenceCode'], 'gizli');

    $this->postJson('/webhooks/iyzico', $p, ['X-IYZ-SIGNATURE-V3' => $sig])->assertOk();
    $this->postJson('/webhooks/iyzico', $p, ['X-IYZ-SIGNATURE-V3' => str_repeat('0', 64)])->assertUnauthorized();
});

it('ignores renewal reports the provider does not confirm', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID');

    // A forged "success" (no signature required by default) must not keep the plan for free.
    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-forged'))->assertOk();
    expect(freshSub($pair)->status)->toBe(SubscriptionStatus::PastDue);

    // …and a forged "failure" must not push an active, paid subscription into past due.
    $active = activeSubscription(['provider_subscription_ref' => 'sub-2']);
    app(SubscriptionGateway::class)->settleSubscription('2', 'ACTIVE');
    $this->postJson('/webhooks/iyzico', subEvent('failure', 'ord-y', 'sub-2'))->assertOk();
    expect(freshSub($active)->status)->toBe(SubscriptionStatus::Active);
});

// Review C1: iyzico's retry reuses the failed order's reference.
it('recovers when a retry of the same order succeeds', function () {
    $pair = activeSubscription();
    Carbon::setTestNow('2027-02-04 06:05:00');
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID');
    $this->postJson('/webhooks/iyzico', subEvent('failure', 'ord-2'))->assertOk();

    Carbon::setTestNow('2027-02-05 07:00:00');
    app(SubscriptionGateway::class)->settleSubscription('1', 'ACTIVE');
    $this->postJson('/webhooks/iyzico', subEvent('success', 'ord-2'))->assertOk();

    expect(freshSub($pair)->status)->toBe(SubscriptionStatus::Active);
});

// Review I6: the webhook may never arrive.
it('asks the provider before downgrading and keeps a subscription it says is active', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    app(SubscriptionGateway::class)->settleSubscription('1', 'ACTIVE'); // a retry went through, its webhook got lost

    Carbon::setTestNow('2027-02-11 07:00:00');
    app(EnforceSubscriptions::class)->handle();

    expect(freshSub($pair)->status)->toBe(SubscriptionStatus::Active)
        ->and($pair[0]->fresh()->plan_code)->toBe('standart')
        ->and(app(SubscriptionGateway::class)->callsTo('cancelSubscription'))->toBe([]);
});

it('syncs an active subscription whose period ended without a webhook', function () {
    $pair = activeSubscription();
    app(SubscriptionGateway::class)->settleSubscription('1', 'ACTIVE');
    Carbon::setTestNow('2027-02-05 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect(freshSub($pair)->current_period_end->toDateString())->toBe('2027-03-04');

    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID');
    Carbon::setTestNow('2027-03-05 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect(freshSub($pair)->status)->toBe(SubscriptionStatus::PastDue);
});

// Review I9
it('retries a provider cancel that failed at downgrade time', function () {
    $pair = activeSubscription(['status' => 'past_due', 'past_due_since' => '2027-02-04 06:00:00', 'last_failed_order_ref' => 'ord-2']);
    app(SubscriptionGateway::class)->settleSubscription('1', 'UNPAID');
    app(SubscriptionGateway::class)->failNext('cancelSubscription');

    Carbon::setTestNow('2027-02-11 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect(freshSub($pair)->provider_cancel_pending)->toBeTrue()->and($pair[0]->fresh()->plan_code)->toBe('baslangic');

    Carbon::setTestNow('2027-02-12 07:00:00');
    app(EnforceSubscriptions::class)->handle();
    expect(freshSub($pair)->provider_cancel_pending)->toBeFalse()
        ->and(app(SubscriptionGateway::class)->callsTo('cancelSubscription'))->toBe([['sub-1']]);
});
