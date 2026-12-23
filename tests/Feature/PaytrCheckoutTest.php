<?php

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\TenantProfile;
use App\Payments\Checkout\StartCheckout;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Mail::fake();
    Carbon::setTestNow('2027-01-04 06:00:00');
    config(['payments.driver' => 'iyzico']); // own() builds the real PayTR driver; PayTR itself is faked below
});
afterEach(fn () => Carbon::setTestNow());

/** A Profesyonel tenant on its own PayTR store with a ₺450 package; returns [tenant, order]. */
function paytrOrder(): array
{
    [$tenant, , $service, $customer] = bookingFixture();
    $order = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $service, $customer) {
        TenantProfile::query()->updateOrCreate([], ['headline' => $tenant->name, 'address' => 'Moda Cd. 5, Kadıköy', 'whatsapp_phone' => '+905321110000']);
        TenantPaymentAccount::create(['provider' => 'paytr', 'merchant_id' => '123456', 'api_key' => 'merchant-key', 'secret_key' => 'merchant-salt', 'verified_at' => now()]);
        $package = Offer::factory()->package()->create(['name' => '5 Seans Paketi', 'price_minor' => 45000]);
        $package->packageServices()->attach($service);

        return app(StartCheckout::class)->forPurchase($package, $customer, 'sözleşme', '85.1.2.3')['order'];
    });
    app(CurrentTenant::class)->clear();

    return [$tenant, $order];
}

function paytrStatus(array $answer): void
{
    Http::fake([
        'https://www.paytr.com/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'TOKEN123']),
        'https://www.paytr.com/odeme/durum-sorgu' => Http::response($answer),
    ]);
}

/** PayTR redirects to exactly the URL we gave it, signature included. */
function paytrReturn(Order $order, string $result): string
{
    return URL::temporarySignedRoute('payment.paytr.return', now()->addHour(), [$order->id, $result]);
}

function freshOrder(Tenant $tenant, Order $order): Order
{
    return app(CurrentTenant::class)->run($tenant, fn () => $order->fresh());
}

const PAID = ['status' => 'success', 'payment_amount' => '450', 'payment_total' => '450'];
const NOT_YET = ['status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile islem bulunamadi'];

it('opens the PayTR iframe for an own-store order', function () {
    paytrStatus(NOT_YET);
    [, $order] = paytrOrder();

    expect($order->provider_token)->toBe($order->id)->and($order->provider_account)->toBe('own');
});

it('does not fail an order on the ok return before PayTR has it', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get(paytrReturn($order, 'ok'))->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Pending);
});

it('pays the order on the ok return when the status query confirms it', function () {
    paytrStatus(PAID);
    [$tenant, $order] = paytrOrder();

    $this->get(paytrReturn($order, 'ok'))->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Paid);
});

it('fails the order on the fail return', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get(paytrReturn($order, 'fail'))->assertOk();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Failed);
});

it('sends the top window back to the tenant page', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get(paytrReturn($order, 'ok'))->assertOk()
        ->assertSee('window.top.location.replace', false)->assertSee(tenantUrl($tenant->slug, "?odeme={$order->id}"), false);
});

it('ignores a return for an unknown order', function () {
    $this->get(URL::temporarySignedRoute('payment.paytr.return', now()->addHour(), ['01jdxyzorder0000000000000a', 'ok']))->assertRedirect('/');
    $this->get('/odeme/paytr/x/maybe')->assertNotFound();
});

// Anyone who learns an order id must not be able to fail it while the customer is still paying.
it('refuses an unsigned or expired return', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    $this->get("/odeme/paytr/{$order->id}/fail")->assertForbidden();
    $this->get(URL::temporarySignedRoute('payment.paytr.return', now()->subMinute(), [$order->id, 'fail']))->assertForbidden();

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Pending);
});

function notify(Order $order, string $status = 'success', ?string $hash = null)
{
    $total = '45000';
    $hash ??= base64_encode(hash_hmac('sha256', $order->id.'merchant-salt'.$status.$total, 'merchant-key', true));

    return test()->post('/webhooks/paytr', [
        'merchant_oid' => $order->id, 'status' => $status, 'total_amount' => $total, 'hash' => $hash,
        'payment_type' => 'card', 'currency' => 'TL', 'payment_amount' => $total, 'test_mode' => '0',
    ]);
}

it('pays an order when PayTR notifies and the status query confirms', function () {
    paytrStatus(PAID);
    [$tenant, $order] = paytrOrder();

    $response = notify($order);

    $response->assertOk();
    expect($response->getContent())->toBe('OK');
    $order = freshOrder($tenant, $order);
    expect($order->status)->toBe(OrderStatus::Paid)->and($order->payout_status)->toBe(PayoutStatus::Direct);
});

it('answers OK again for a repeated notification', function () {
    paytrStatus(PAID);
    [$tenant, $order] = paytrOrder();

    notify($order);
    $again = notify($order);

    expect($again->getContent())->toBe('OK')->and(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Paid);
});

it('rejects a notification with a bad hash', function () {
    paytrStatus(PAID);
    [$tenant, $order] = paytrOrder();

    notify($order, hash: 'forged')->assertStatus(400);

    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Pending);
});

it('pays only what the status query confirms', function () {
    paytrStatus(NOT_YET);
    [$tenant, $order] = paytrOrder();

    expect(notify($order)->getContent())->toBe('OK')
        ->and(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Pending);
});

it('answers OK for an unknown order so PayTR stops retrying', function () {
    expect($this->post('/webhooks/paytr', ['merchant_oid' => '01jdxyzorder0000000000000a', 'status' => 'success', 'total_amount' => '1', 'hash' => 'x'])->getContent())->toBe('OK');
});

it('records PayTR as the order\'s provider', function () {
    paytrStatus(NOT_YET);
    [, $order] = paytrOrder();

    expect($order->provider)->toBe('paytr');
});

it('refunds a mismatched payment through PayTR with the order id', function () {
    paytrStatus(['status' => 'success', 'payment_amount' => '400', 'test_mode' => '0']);
    Http::fake(['https://www.paytr.com/odeme/iade' => Http::response(['status' => 'success', 'merchant_oid' => 'x', 'return_amount' => '400.00'])]);
    [$tenant, $order] = paytrOrder();

    $this->get(paytrReturn($order, 'ok'))->assertOk();

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/odeme/iade') && $r['merchant_oid'] === $order->id && $r['return_amount'] === '400.00');
    expect(freshOrder($tenant, $order)->status)->toBe(OrderStatus::Refunded);
});
