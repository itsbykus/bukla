<?php

use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\SubMerchant;
use App\Payments\PaymentProviderError;
use App\Payments\Paytr\PaytrAmount;
use App\Payments\Paytr\PaytrGateway;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const PAYTR = 'https://www.paytr.com';

function paytrGateway(): PaytrGateway
{
    return new PaytrGateway('123456', 'merchant-key', 'merchant-salt', PAYTR, false);
}

/** The documented hash (dev.paytr.com): base64 of raw HMAC-SHA256 keyed with merchant_key. */
function paytrHash(string $message): string
{
    return base64_encode(hash_hmac('sha256', $message, 'merchant-key', true));
}

function paytrRequest(): CheckoutRequest
{
    return new CheckoutRequest(
        orderId: '01jdxyzorder0000000000000a', amount: Money::of(45000, 'TRY'), itemId: 'offer-7', itemName: '5 Seans Paketi',
        subMerchantKey: null, subMerchantPrice: null,
        buyer: new Buyer('42', 'Zeynep', 'Kaya', 'zeynep@example.com', '+905321234567', 'Moda Cd. 5', '85.1.2.3'),
        callbackUrl: 'https://bukla.app/odeme/donus',
    );
}

it('asks PayTR for a token with the documented hash', function () {
    Http::fake([PAYTR.'/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'TOKEN123'])]);

    $session = paytrGateway()->startCheckout(paytrRequest());

    $basket = base64_encode(json_encode([['5 Seans Paketi', '450.00', 1]]));
    Http::assertSent(function (Request $request) use ($basket) {
        $d = $request->data();

        return $d['merchant_id'] === '123456' && $d['merchant_oid'] === '01jdxyzorder0000000000000a' && $d['payment_amount'] === '45000'
            && $d['currency'] === 'TL' && $d['no_installment'] === '1' && $d['max_installment'] === '0' && $d['test_mode'] === '0'
            && $d['user_basket'] === $basket && $d['user_ip'] === '85.1.2.3' && $d['email'] === 'zeynep@example.com'
            && str_contains($d['merchant_ok_url'], '/odeme/paytr/01jdxyzorder0000000000000a/ok?expires=') && str_contains($d['merchant_fail_url'], 'signature=')
            && ! isset($d['merchant_key']) && ! isset($d['merchant_salt']) // never sent
            && $d['paytr_token'] === paytrHash('123456'.'85.1.2.3'.'01jdxyzorder0000000000000a'.'zeynep@example.com'.'45000'.$basket.'1'.'0'.'TL'.'0'.'merchant-salt');
    });
    expect($session->token)->toBe('01jdxyzorder0000000000000a')->and($session->formHtml)->toContain('https://www.paytr.com/odeme/guvenli/TOKEN123');
});

it('reports a refused token request', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'failed', 'reason' => 'Zorunlu alan degeri gecersiz: merchant_id'])]);

    expect(fn () => paytrGateway()->startCheckout(paytrRequest()))->toThrow(PaymentProviderError::class);
});

it('reads a paid order from the status query', function () {
    Http::fake([PAYTR.'/odeme/durum-sorgu' => Http::response(['status' => 'success', 'payment_amount' => '450', 'payment_total' => '450', 'kesinti_tutari' => '13.46'])]);

    $result = paytrGateway()->fetchCheckout('oid1');

    Http::assertSent(fn (Request $r) => $r['merchant_oid'] === 'oid1' && $r['paytr_token'] === paytrHash('123456'.'oid1'.'merchant-salt'));
    expect($result->paid)->toBeTrue()->and($result->basketId)->toBe('oid1')->and($result->transactionId)->toBe('oid1')
        ->and($result->paidAmount->amount)->toBe(45000)->and($result->providerFee->amount)->toBe(1346)->and($result->fraudStatus)->toBe(1);
});

it('treats an unknown order as not paid yet', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile islem bulunamadi'])]);

    $result = paytrGateway()->fetchCheckout('oid1');

    expect($result->paid)->toBeFalse()->and($result->failureReason)->toBe('paytr:not_paid')->and($result->fraudStatus)->toBe(1);
});

it('throws a retryable error on other status query errors', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'error', 'err_no' => '003', 'err_msg' => 'paytr_token gonderilmedi veya gecersiz'])]);

    try {
        paytrGateway()->fetchCheckout('oid1');
        $this->fail('no error');
    } catch (PaymentProviderError $e) {
        expect($e->providerCode)->toBe('paytr:003')->and($e->retryable)->toBeTrue();
    }
});

it('refunds with the amount in lira', function () {
    Http::fake([PAYTR.'/odeme/iade' => Http::response(['status' => 'success', 'is_test' => 0, 'merchant_oid' => 'oid1', 'return_amount' => '11.97'])]);

    $reference = paytrGateway()->refundItem('oid1', Money::of(1197, 'TRY'), '127.0.0.1');

    Http::assertSent(fn (Request $r) => $r['return_amount'] === '11.97' && $r['paytr_token'] === paytrHash('123456'.'oid1'.'11.97'.'merchant-salt'));
    expect($reference)->toBe('oid1');
});

it('reports a refused refund', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'error', 'err_no' => '009', 'err_msg' => 'Toplam iade tutari odeme tutarindan fazla olamaz'])]);

    expect(fn () => paytrGateway()->refundItem('oid1', Money::of(1197, 'TRY'), '127.0.0.1'))->toThrow(PaymentProviderError::class);
});

it('verifies credentials with a status query for a made-up order', function () {
    Http::fakeSequence(PAYTR.'/*')
        ->push(['status' => 'error', 'err_no' => '004', 'err_msg' => 'merchant_oid ile islem bulunamadi'])
        ->push(['status' => 'error', 'err_no' => '003', 'err_msg' => 'paytr_token gonderilmedi veya gecersiz'])
        ->pushStatus(500);

    expect(paytrGateway()->verifyCredentials())->toBeTrue()
        ->and(paytrGateway()->verifyCredentials())->toBeFalse()
        ->and(paytrGateway()->verifyCredentials())->toBeFalse();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/odeme/iade'));
});

it('reads PayTR amounts into minor units', function () {
    expect(PaytrAmount::toMinor('10,8'))->toBe(1080)
        ->and(PaytrAmount::toMinor('450'))->toBe(45000)
        ->and(PaytrAmount::toMinor('1234.56'))->toBe(123456)
        ->and(PaytrAmount::toMinor('0.05'))->toBe(5)
        ->and(PaytrAmount::toTl(Money::of(1197, 'TRY')))->toBe('11.97')
        ->and(PaytrAmount::toTl(Money::of(45000, 'TRY')))->toBe('450.00');
});

it('has no sub-merchants', function () {
    paytrGateway()->approveItem('oid1'); // nothing to release on the tenant's own account

    expect(fn () => paytrGateway()->registerSubMerchant((new ReflectionClass(SubMerchant::class))->newInstanceWithoutConstructor()))->toThrow(PaymentProviderError::class);
});

it('does not count a test payment on a live store', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'success', 'payment_amount' => '450', 'test_mode' => '1'])]);

    $result = paytrGateway()->fetchCheckout('oid1');

    expect($result->paid)->toBeFalse()->and($result->failureReason)->toBe('paytr:test_payment');
});

it('does not count a payment already refunded at PayTR', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'success', 'payment_amount' => '450', 'test_mode' => '0', 'returns' => [['return_amount' => '450', 'return_date' => '2027-01-04 10:00:00']]])]);

    $result = paytrGateway()->fetchCheckout('oid1');

    expect($result->paid)->toBeFalse()->and($result->failureReason)->toBe('paytr:refunded');
});

// Final review I1: a format surprise must stop the order, never turn into a wrong "full" refund.
it('refuses PayTR amounts it cannot read', function (string $amount) {
    expect(fn () => PaytrAmount::toMinor($amount))->toThrow(InvalidArgumentException::class);
})->with(['thousands separator' => '1.234,56', 'empty' => '', 'text' => 'abc', 'three decimals' => '1.234']);

it('retries later when the status query amount is unreadable', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'success', 'payment_amount' => '1.234,56', 'test_mode' => '0'])]);

    try {
        paytrGateway()->fetchCheckout('oid1');
        $this->fail('no error');
    } catch (PaymentProviderError $e) {
        expect($e->retryable)->toBeTrue()->and($e->providerCode)->toBe('paytr:amount');
    }
});

it('treats a failed payment as not paid', function () {
    Http::fake([PAYTR.'/*' => Http::response(['status' => 'failed', 'err_msg' => 'odeme basarisiz'])]);

    expect(paytrGateway()->fetchCheckout('oid1')->paid)->toBeFalse();
});

it('sends a plain e-mail address to PayTR', function () {
    Http::fake([PAYTR.'/odeme/api/get-token' => Http::response(['status' => 'success', 'token' => 'T'])]);
    $request = paytrRequest();
    $buyer = new Buyer('42', 'Zeynep', 'Kaya', 'zeynep@örnek.com', '+905321234567', 'Moda Cd. 5', '85.1.2.3');

    paytrGateway()->startCheckout(new CheckoutRequest($request->orderId, $request->amount, $request->itemId, $request->itemName, null, null, $buyer, $request->callbackUrl));

    Http::assertSent(fn (Request $r) => $r['email'] === 'noreply@'.config('bukla.app_domain'));
});
