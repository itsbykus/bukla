<?php

use App\Enums\OrderStatus;
use App\Payments\Fake\FakeGateway;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;

it('binds the fake gateway by default and the iyzico gateway when configured', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class)
        ->and(app(SubscriptionGateway::class))->toBe(app(PaymentGateway::class));

    app()->forgetInstance(PaymentGateway::class);
    config(['payments.driver' => 'iyzico', 'payments.iyzico.api_key' => 'k', 'payments.iyzico.secret_key' => 's']);

    expect(app(PaymentGateway::class))->toBeInstanceOf(IyzicoGateway::class);
});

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

it('keeps checkouts across requests in a serializing cache store', function () {
    config(['cache.default' => 'file']);
    $first = new FakeGateway;
    $session = $first->startCheckout(fakeCheckoutRequest('01SERIAL'));

    $next = new FakeGateway; // a later request
    $next->settle($session->token, paid: true);

    expect((new FakeGateway)->fetchCheckout($session->token)->basketId)->toBe('01SERIAL');
});

// Review I1
it('refuses an unknown payment driver', function () {
    app()->forgetInstance(PaymentGateway::class);
    config(['payments.driver' => 'iyzco']);

    app(PaymentGateway::class);
})->throws(InvalidArgumentException::class);

it('refuses the fake gateway in production', function () {
    app()->forgetInstance(PaymentGateway::class);
    app()->detectEnvironment(fn () => 'production');

    try {
        app(PaymentGateway::class);
        $this->fail('expected the fake driver to be refused');
    } catch (InvalidArgumentException $e) {
        expect($e->getMessage())->toContain('PAYMENT_DRIVER');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

it('ignores the fake outcome button outside local and testing', function () {
    $fx = paidFixture(['slug' => 'staging']);
    $order = pendingOrder($fx);
    app()->detectEnvironment(fn () => 'staging');

    try {
        $this->post('/odeme/donus', ['token' => $order->provider_token, 'outcome' => 'paid'])->assertRedirect();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    app(CurrentTenant::class)->run($fx[0], fn () => expect($order->fresh()->status)->not->toBe(OrderStatus::Paid));
});
