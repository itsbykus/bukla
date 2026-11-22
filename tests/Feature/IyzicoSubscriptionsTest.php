<?php

use App\Enums\BillingInterval;
use App\Payments\Data\BillingCustomer;
use App\Payments\Data\SubscriptionCheckoutRequest;
use App\Payments\Iyzico\IyzicoClient;
use App\Payments\Iyzico\IyzicoSubscriptions;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const IYZS = 'https://sandbox-api.iyzipay.com';

function iyzicoSubscriptions(): IyzicoSubscriptions
{
    return new IyzicoSubscriptions(new IyzicoClient('k', 's', IYZS, fn () => '42'));
}

function subOk(array $data = [], array $top = []): array
{
    return ['status' => 'success', 'systemTime' => 1] + $top + ($data === [] ? [] : ['data' => $data]);
}

it('creates a product and a monthly recurring plan', function () {
    Http::fake([
        IYZS.'/v2/subscription/products' => Http::response(subOk(['referenceCode' => 'prod-1'])),
        IYZS.'/v2/subscription/products/prod-1/pricing-plans' => Http::response(subOk(['referenceCode' => 'plan-1'])),
    ]);

    $gateway = iyzicoSubscriptions();
    expect($gateway->createProduct('Bukla Standart'))->toBe('prod-1')
        ->and($gateway->createPricingPlan('prod-1', 'Standart aylık', Money::of(29900, 'TRY'), BillingInterval::Monthly))->toBe('plan-1');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/products') && $r['name'] === 'Bukla Standart');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/pricing-plans')
        && $r['planPaymentType'] === 'RECURRING' && $r['paymentInterval'] === 'MONTHLY' && $r['paymentIntervalCount'] === 1
        && $r['price'] === '299.00' && $r['currencyCode'] === 'TRY' && $r['name'] === 'Standart aylık');
});

it('uses YEARLY for the yearly plan', function () {
    Http::fake([IYZS.'/*' => Http::response(subOk(['referenceCode' => 'plan-y']))]);

    iyzicoSubscriptions()->createPricingPlan('prod-1', 'Standart yıllık', Money::of(299000, 'TRY'), BillingInterval::Yearly);

    Http::assertSent(fn (Request $r) => $r['paymentInterval'] === 'YEARLY' && $r['price'] === '2990.00');
});

it('starts an active subscription checkout for a customer', function () {
    Http::fake([IYZS.'/v2/subscription/checkoutform/initialize' => Http::response(subOk([], [
        'token' => 'stok', 'checkoutFormContent' => '<script>sub()</script>', 'tokenExpireTime' => 1800,
    ]))]);

    $session = iyzicoSubscriptions()->startSubscriptionCheckout(new SubscriptionCheckoutRequest(
        'plan-1', 'https://bukla.test/abonelik/donus',
        new BillingCustomer('Ayşe', 'Yılmaz', 'ayse@example.com', '+905321234567', '11111111111', 'Moda Cad. 1', 'İstanbul'),
    ));

    expect($session->token)->toBe('stok')->and($session->formHtml)->toBe('<script>sub()</script>');
    Http::assertSent(fn (Request $r) => $r['pricingPlanReferenceCode'] === 'plan-1'
        && $r['subscriptionInitialStatus'] === 'ACTIVE' && $r['callbackUrl'] === 'https://bukla.test/abonelik/donus'
        && $r['customer']['identityNumber'] === '11111111111' && $r['customer']['gsmNumber'] === '+905321234567'
        && $r['customer']['billingAddress']['city'] === 'İstanbul' && $r['customer']['billingAddress']['country'] === 'Turkey'
        && $r['customer']['billingAddress']['contactName'] === 'Ayşe Yılmaz');
});

it('reads the subscription from the data envelope', function () {
    Http::fake([
        IYZS.'/v2/subscription/checkoutform/stok' => Http::response(subOk([
            'referenceCode' => 'sub-1', 'customerReferenceCode' => 'cus-1', 'subscriptionStatus' => 'ACTIVE',
            'startDate' => 1798761600000, 'endDate' => null,
        ])),
        IYZS.'/v2/subscription/subscriptions/sub-1' => Http::response(subOk([
            'referenceCode' => 'sub-1', 'customerReferenceCode' => 'cus-1', 'subscriptionStatus' => 'UNPAID',
        ])),
    ]);

    $info = iyzicoSubscriptions()->fetchSubscriptionCheckout('stok');
    expect($info->ref)->toBe('sub-1')
        ->and($info->customerRef)->toBe('cus-1')
        ->and($info->status)->toBe('ACTIVE')
        ->and($info->startedAt->utc()->toDateString())->toBe('2027-01-01')
        ->and($info->endsAt)->toBeNull()
        ->and(iyzicoSubscriptions()->getSubscription('sub-1')->status)->toBe('UNPAID');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && $r->hasHeader('Authorization', 'IYZWSv2 '.base64_encode('apiKey:k&randomKey:42&signature:'.hash_hmac('sha256', '42/v2/subscription/checkoutform/stok', 's'))));
});

it('cancels, retries and changes plan with the documented paths', function () {
    Http::fake([IYZS.'/*' => Http::response(subOk())]);
    $gateway = iyzicoSubscriptions();

    $gateway->cancelSubscription('sub-1');
    $gateway->retryPayment('ord-9');
    $gateway->changePlan('sub-1', 'plan-2');

    Http::assertSent(fn (Request $r) => $r->url() === IYZS.'/v2/subscription/subscriptions/sub-1/cancel' && $r->method() === 'POST');
    Http::assertSent(fn (Request $r) => $r->url() === IYZS.'/v2/subscription/operation/retry' && $r['referenceCode'] === 'ord-9');
    Http::assertSent(fn (Request $r) => $r->url() === IYZS.'/v2/subscription/subscriptions/sub-1/upgrade'
        && $r['upgradePeriod'] === 'NOW' && $r['newPricingPlanReferenceCode'] === 'plan-2');
});

it('starts a card update form', function () {
    Http::fake([IYZS.'/v2/subscription/card-update/checkoutform/initialize' => Http::response(subOk([], ['token' => 'ctok', 'checkoutFormContent' => '<p>kart</p>']))]);

    expect(iyzicoSubscriptions()->startCardUpdate('cus-1', 'sub-1', 'https://bukla.test/abonelik/donus')->token)->toBe('ctok');
    Http::assertSent(fn (Request $r) => $r['customerReferenceCode'] === 'cus-1' && $r['subscriptionReferenceCode'] === 'sub-1');
});
