<?php

use App\Enums\OrderStatus;
use App\Payments\Iyzico\WebhookSignature;
use App\Payments\PaymentGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

function hppPayload(string $token): array
{
    return [
        'paymentConversationId' => 'conv-1', 'merchantId' => 'm-1', 'token' => $token, 'status' => 'SUCCESS',
        'iyziReferenceCode' => 'ref-1', 'iyziEventType' => 'CHECKOUT_FORM_AUTH', 'iyziEventTime' => 1, 'iyziPaymentId' => 'pay-1',
    ];
}

function hppSignature(array $p, string $secret): string
{
    return hash_hmac('sha256', $secret.$p['iyziEventType'].$p['iyziPaymentId'].$p['token'].$p['paymentConversationId'].$p['status'], $secret);
}

beforeEach(fn () => config(['payments.iyzico.secret_key' => 'gizli', 'payments.iyzico.merchant_id' => 'm-1']));

it('accepts a valid V3 signature and rejects a wrong one', function () {
    $payload = hppPayload('tok-x');
    $good = hppSignature($payload, 'gizli');

    $this->postJson('/webhooks/iyzico', $payload, ['X-IYZ-SIGNATURE-V3' => $good])->assertOk();
    $this->postJson('/webhooks/iyzico', $payload, ['X-IYZ-SIGNATURE-V3' => substr_replace($good, $good[0] === 'a' ? 'b' : 'a', 0, 1)])->assertUnauthorized();

    expect(WebhookSignature::verifyHpp($payload, 'gizli', $good))->toBeTrue();
});

it('verifies subscription notifications with the merchant id', function () {
    $p = ['orderReferenceCode' => 'o-1', 'customerReferenceCode' => 'c-1', 'subscriptionReferenceCode' => 's-1', 'iyziEventType' => 'subscription.order.success'];
    $sig = hash_hmac('sha256', 'm-1'.'gizli'.'subscription.order.success'.'s-1'.'o-1'.'c-1', 'gizli');

    expect(WebhookSignature::verifySubscription($p, 'm-1', 'gizli', $sig))->toBeTrue()
        ->and(WebhookSignature::verifySubscription($p, 'm-2', 'gizli', $sig))->toBeFalse();
});

it('requires a signature when configured', function () {
    config(['payments.iyzico.webhook_signature_required' => true]);

    $this->postJson('/webhooks/iyzico', hppPayload('tok-x'))->assertUnauthorized();
});

it('reconciles an order from the HPP notification', function () {
    $fx = paidFixture();
    $order = pendingOrder($fx);
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);

    $this->postJson('/webhooks/iyzico', hppPayload($order->provider_token))->assertOk();

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->toBe(OrderStatus::Paid));
});

it('answers 200 to an unknown token so iyzico stops retrying', function () {
    $this->postJson('/webhooks/iyzico', hppPayload('bilinmeyen'))->assertOk();
});
