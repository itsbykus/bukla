<?php

use App\Enums\SubMerchantType;
use App\Payments\Data\SubMerchant;
use App\Payments\Iyzico\IyzicoClient;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const IYZ = 'https://sandbox-api.iyzipay.com';

function iyzicoGateway(): IyzicoGateway
{
    return new IyzicoGateway(new IyzicoClient('k', 's', IYZ, fn () => '123456789'));
}

function personalMerchant(): SubMerchant
{
    return new SubMerchant(SubMerchantType::Personal, '01TENANT', 'Ayşe', 'Yılmaz', 'ayse@example.com', '+905321234567',
        'Moda Cad. 1', 'TR330006100519786457841326', '10000000146', null, null, null);
}

function ok(array $body = []): array
{
    return ['status' => 'success', 'locale' => 'tr', 'systemTime' => 1, 'conversationId' => 'c'] + $body;
}

it('signs requests the IYZWSv2 way', function () {
    Http::fake([IYZ.'/*' => Http::response(ok(['subMerchantKey' => 'smk']))]);

    iyzicoGateway()->registerSubMerchant(personalMerchant());

    Http::assertSent(function (Request $request) {
        $body = $request->body();
        $signature = hash_hmac('sha256', '123456789'.'/onboarding/submerchant'.$body, 's');
        $expected = 'IYZWSv2 '.base64_encode("apiKey:k&randomKey:123456789&signature:{$signature}");

        return $request->hasHeader('Authorization', $expected)
            && $request->hasHeader('x-iyzi-rnd', '123456789')
            && $request->hasHeader('Content-Type', 'application/json')
            && json_decode($body, true)['subMerchantExternalId'] === '01TENANT';
    });
});

it('registers a personal sub-merchant and returns its key', function () {
    Http::fake([IYZ.'/onboarding/submerchant' => Http::response(ok(['subMerchantKey' => 'smk-1']))]);

    expect(iyzicoGateway()->registerSubMerchant(personalMerchant()))->toBe('smk-1');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r['subMerchantType'] === 'PERSONAL'
        && $r['identityNumber'] === '10000000146'
        && $r['iban'] === 'TR330006100519786457841326'
        && $r['contactName'] === 'Ayşe' && $r['contactSurname'] === 'Yılmaz'
        && $r['gsmNumber'] === '+905321234567'
        && $r['currency'] === 'TRY' && $r['locale'] === 'tr');
});

it('sends company fields for a limited company', function () {
    Http::fake([IYZ.'/*' => Http::response(ok(['subMerchantKey' => 'smk-2']))]);
    $m = new SubMerchant(SubMerchantType::LimitedCompany, '01T', 'Ali', 'Kaya', 'a@x.com', '+905321234567', 'Adres',
        'TR330006100519786457841326', '10000000146', 'Kadıköy', '1234567890', 'Kaya Ltd. Şti.');

    iyzicoGateway()->registerSubMerchant($m);

    Http::assertSent(fn (Request $r) => $r['subMerchantType'] === 'LIMITED_OR_JOINT_STOCK_COMPANY'
        && $r['taxOffice'] === 'Kadıköy' && $r['taxNumber'] === '1234567890' && $r['legalCompanyTitle'] === 'Kaya Ltd. Şti.');
});

it('updates a sub-merchant with PUT and without the type', function () {
    Http::fake([IYZ.'/*' => Http::response(ok())]);

    iyzicoGateway()->updateSubMerchant(personalMerchant(), 'smk-1');

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && $r->url() === IYZ.'/onboarding/submerchant'
        && $r['subMerchantKey'] === 'smk-1'
        && ! array_key_exists('subMerchantType', $r->data()));
});

it('starts a marketplace checkout with the commission split', function () {
    Http::fake([IYZ.'/payment/iyzipos/checkoutform/initialize/auth/ecom' => Http::response(ok([
        'token' => 'tok-1', 'checkoutFormContent' => base64_encode('<script>iyzi()</script>'), 'paymentPageUrl' => 'https://pay/tok-1',
    ]))]);

    $session = iyzicoGateway()->startCheckout(fakeCheckoutRequest('01ORDER'));

    expect($session->token)->toBe('tok-1')
        ->and($session->formHtml)->toBe('<script>iyzi()</script>')
        ->and($session->pageUrl)->toBe('https://pay/tok-1');

    Http::assertSent(function (Request $r) {
        $item = $r['basketItems'][0];

        return $r['price'] === '450.00' && $r['paidPrice'] === '450.00' && $r['currency'] === 'TRY'
            && $r['basketId'] === '01ORDER' && $r['conversationId'] === '01ORDER'
            && $r['paymentGroup'] === 'PRODUCT' && $r['callbackUrl'] === 'https://bukla.test/odeme/donus'
            && $item['id'] === 'offer-1' && $item['itemType'] === 'VIRTUAL' && $item['category1'] !== ''
            && $item['price'] === '450.00' && $item['subMerchantKey'] === 'sm-1' && $item['subMerchantPrice'] === '414.00'
            && $r['buyer']['identityNumber'] === '11111111111' && $r['buyer']['city'] === 'Istanbul' && $r['buyer']['country'] === 'Turkey'
            && $r['buyer']['ip'] === '127.0.0.1'
            && $r['billingAddress']['contactName'] === 'Zeynep Kaya' && isset($r['shippingAddress']['address']);
    });
});

it('reads a successful checkout result', function () {
    Http::fake([IYZ.'/payment/iyzipos/checkoutform/auth/ecom/detail' => Http::response(ok([
        'paymentStatus' => 'SUCCESS', 'paymentId' => '9001', 'paidPrice' => 450.0, 'price' => 450.0, 'basketId' => '01ORDER',
        'fraudStatus' => 1, 'iyziCommissionFee' => 0.25, 'iyziCommissionRateAmount' => 13.05,
        'itemTransactions' => [['paymentTransactionId' => '7001', 'itemId' => 'offer-1', 'transactionStatus' => 1]],
    ]))]);

    $result = iyzicoGateway()->fetchCheckout('tok-1');

    expect($result->paid)->toBeTrue()
        ->and($result->basketId)->toBe('01ORDER')
        ->and($result->paidAmount)->toEqual(Money::of(45000, 'TRY'))
        ->and($result->paymentId)->toBe('9001')
        ->and($result->transactionId)->toBe('7001')
        ->and($result->providerFee->amount)->toBe(1330)
        ->and($result->fraudStatus)->toBe(1);

    Http::assertSent(fn (Request $r) => $r['token'] === 'tok-1');
});

it('reads a failed or rejected checkout result as not paid', function (array $body) {
    Http::fake([IYZ.'/*' => Http::response(ok($body + ['basketId' => '01ORDER']))]);

    $result = iyzicoGateway()->fetchCheckout('tok-1');

    expect($result->paid)->toBeFalse()->and($result->basketId)->toBe('01ORDER');
})->with([
    'failure' => [['paymentStatus' => 'FAILURE', 'errorMessage' => 'Yetersiz bakiye', 'fraudStatus' => 1]],
    'fraud rejected' => [['paymentStatus' => 'SUCCESS', 'paidPrice' => 450, 'fraudStatus' => -1, 'itemTransactions' => [['paymentTransactionId' => '1']]]],
    'under review' => [['paymentStatus' => 'SUCCESS', 'paidPrice' => 450, 'fraudStatus' => 0, 'itemTransactions' => [['paymentTransactionId' => '1']]]],
]);

it('turns an iyzico failure into PaymentProviderError with its code', function () {
    Http::fake([IYZ.'/*' => Http::response(['status' => 'failure', 'errorCode' => '2001', 'errorMessage' => 'Geçersiz IBAN'], 400)]);

    try {
        iyzicoGateway()->registerSubMerchant(personalMerchant());
        $this->fail('expected PaymentProviderError');
    } catch (PaymentProviderError $e) {
        expect($e->providerCode)->toBe('2001')->and($e->getMessage())->toBe('Geçersiz IBAN')->and($e->retryable)->toBeFalse();
    }
});

it('marks server errors and timeouts as retryable', function () {
    Http::fake([IYZ.'/*' => Http::response('Bad gateway', 502)]);

    expect(fn () => iyzicoGateway()->approveItem('7001'))
        ->toThrow(fn (PaymentProviderError $e) => expect($e->retryable)->toBeTrue());
});

it('approves an item and refunds a part of it', function () {
    Http::fake([
        IYZ.'/payment/iyzipos/item/approve' => Http::response(ok(['paymentTransactionId' => '7001'])),
        IYZ.'/payment/refund' => Http::response(ok(['paymentId' => '9001', 'paymentTransactionId' => '7001', 'price' => 225.0])),
    ]);

    iyzicoGateway()->approveItem('7001');
    $reference = iyzicoGateway()->refundItem('7001', Money::of(22500, 'TRY'), '10.0.0.1');

    expect($reference)->toBe('9001');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/item/approve') && $r['paymentTransactionId'] === '7001');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/payment/refund')
        && $r['paymentTransactionId'] === '7001' && $r['price'] === '225.00' && $r['currency'] === 'TRY' && $r['ip'] === '10.0.0.1');
});

// Review I3: a declined card may come back as status=failure with the payment fields.
it('reads a declined checkout answered with status failure as not paid', function () {
    Http::fake([IYZ.'/*' => Http::response(['status' => 'failure', 'errorCode' => '10051', 'errorMessage' => 'Kart limiti yetersiz',
        'paymentStatus' => 'FAILURE', 'token' => 'tok-1', 'basketId' => '01ORDER'], 200)]);

    $result = iyzicoGateway()->fetchCheckout('tok-1');

    expect($result->paid)->toBeFalse()->and($result->basketId)->toBe('01ORDER')->and($result->failureReason)->toBe('Kart limiti yetersiz');
});
