<?php

use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Fake\FakeGateway;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Support\Money;

function fakeCheckoutRequest(string $orderId = '01ORDER'): CheckoutRequest
{
    return new CheckoutRequest(
        orderId: $orderId,
        amount: Money::of(45000, 'TRY'),
        itemId: 'offer-1',
        itemName: 'Saç kesimi',
        subMerchantKey: 'sm-1',
        subMerchantPrice: Money::of(41400, 'TRY'),
        buyer: new Buyer('1', 'Zeynep', 'Kaya', 'noreply@bukla.app', '+905321234567', 'Moda', '127.0.0.1'),
        callbackUrl: 'https://bukla.test/odeme/donus',
    );
}

it('binds the fake gateway by default and the iyzico gateway when configured', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class)
        ->and(app(SubscriptionGateway::class))->toBe(app(PaymentGateway::class));

    app()->forgetInstance(PaymentGateway::class);
    config(['payments.driver' => 'iyzico', 'payments.iyzico.api_key' => 'k', 'payments.iyzico.secret_key' => 's']);

    expect(app(PaymentGateway::class))->toBeInstanceOf(IyzicoGateway::class);
})->todo('IyzicoGateway arrives in Task 3');

it('binds one fake gateway for payments and subscriptions by default', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class)
        ->and(app(SubscriptionGateway::class))->toBe(app(PaymentGateway::class));
});

it('records checkout calls and returns the settled result', function () {
    $gateway = app(PaymentGateway::class);

    $session = $gateway->startCheckout(fakeCheckoutRequest());
    expect($gateway->calls[0][0])->toBe('startCheckout')
        ->and($gateway->fetchCheckout($session->token)->paid)->toBeFalse();

    $gateway->settle($session->token, paid: true);
    $result = $gateway->fetchCheckout($session->token);

    expect($result->paid)->toBeTrue()
        ->and($result->basketId)->toBe('01ORDER')
        ->and($result->paidAmount->amount)->toBe(45000)
        ->and($result->transactionId)->not->toBeNull()
        ->and($result->fraudStatus)->toBe(1);
});

it('renders a fake payment page that posts the token to the callback', function () {
    $session = app(PaymentGateway::class)->startCheckout(fakeCheckoutRequest());

    expect($session->formHtml)
        ->toContain('name="token"')
        ->toContain('value="'.$session->token.'"')
        ->toContain('action="https://bukla.test/odeme/donus"');
});

it('raises the queued provider error once', function () {
    $gateway = app(PaymentGateway::class);
    $gateway->failNext('startCheckout', 'X1', retryable: true);

    try {
        $gateway->startCheckout(fakeCheckoutRequest());
        $this->fail('expected PaymentProviderError');
    } catch (PaymentProviderError $e) {
        expect($e->providerCode)->toBe('X1')->and($e->retryable)->toBeTrue();
    }

    expect($gateway->startCheckout(fakeCheckoutRequest())->token)->toStartWith('fake-');
});
