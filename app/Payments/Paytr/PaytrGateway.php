<?php

namespace App\Payments\Paytr;

use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutResult;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubMerchant;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * A tenant's own PayTR store (spec §3, §10; Faz 10): iFrame API, the "Bildirim URL" callback, status
 * query and refund API (dev.paytr.com, read 2026-11-25). No marketplace: the money goes straight to the
 * tenant. merchant_oid is our order id, so it is also the token, payment id and transaction id.
 * Every hash is base64(HMAC-SHA256(message, merchant_key)) with merchant_salt inside the message.
 */
final class PaytrGateway implements PaymentGateway
{
    private const NOT_FOUND = '004'; // status query: no transaction with this merchant_oid

    public function __construct(
        private readonly string $merchantId,
        private readonly string $merchantKey,
        private readonly string $merchantSalt,
        private readonly string $baseUrl,
        private readonly bool $testMode,
    ) {}

    public function registerSubMerchant(SubMerchant $merchant): string
    {
        throw new PaymentProviderError('PayTR has no sub-merchants here', 'paytr:unsupported');
    }

    public function updateSubMerchant(SubMerchant $merchant, string $key): void
    {
        throw new PaymentProviderError('PayTR has no sub-merchants here', 'paytr:unsupported');
    }

    /** A status query for an order that cannot exist: "not found" means PayTR accepted our keys. */
    public function verifyCredentials(): bool
    {
        try {
            $json = $this->statusQuery('bukladogrulama'.time());
        } catch (PaymentProviderError) {
            return false;
        }

        return ($json['status'] ?? null) === 'error' && (string) ($json['err_no'] ?? '') === self::NOT_FOUND;
    }

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        $oid = $request->orderId;
        $amount = (string) $request->amount->amount;
        $basket = base64_encode(json_encode([[$request->itemName, PaytrAmount::toTl($request->amount), 1]]));
        $fields = [
            'merchant_id' => $this->merchantId,
            'user_ip' => $request->buyer->ip,
            'merchant_oid' => $oid,
            'email' => preg_match('/^[\x21-\x7E]+$/', $request->buyer->email) ? $request->buyer->email : 'noreply@'.config('bukla.app_domain'), // PayTR: no Turkish characters
            'payment_amount' => $amount,
            'user_basket' => $basket,
            'no_installment' => '1',
            'max_installment' => '0',
            'currency' => 'TL',
            'test_mode' => $this->testMode ? '1' : '0',
        ];
        $fields['paytr_token'] = $this->hash(implode('', $fields).$this->merchantSalt);

        $json = $this->post('/odeme/api/get-token', $fields + [
            'user_name' => mb_substr(trim("{$request->buyer->name} {$request->buyer->surname}"), 0, 60),
            'user_address' => mb_substr($request->buyer->address, 0, 400),
            'user_phone' => mb_substr($request->buyer->gsmNumber, 0, 20),
            // Signed: only PayTR's redirect (or the customer it carries) may end an order this way.
            'merchant_ok_url' => URL::temporarySignedRoute('payment.paytr.return', now()->addDay(), [$oid, 'ok']),
            'merchant_fail_url' => URL::temporarySignedRoute('payment.paytr.return', now()->addDay(), [$oid, 'fail']),
            'timeout_limit' => (string) config('payments.hold_minutes'),
            'debug_on' => '0',
            'lang' => app()->getLocale() === 'en' ? 'en' : 'tr',
        ]);
        if (($json['status'] ?? null) !== 'success' || blank($json['token'] ?? null)) {
            throw new PaymentProviderError('PayTR token: '.($json['reason'] ?? 'unknown'), 'paytr:token', payload: $json);
        }

        $src = e($this->baseUrl.'/odeme/guvenli/'.$json['token']);

        // The embedded form re-creates scripts one by one: resize only once PayTR's script has loaded.
        return new CheckoutSession($oid, <<<HTML
            <iframe src="{$src}" id="paytriframe" frameborder="0" scrolling="no" style="width:100%;min-height:600px"></iframe>
            <script src="https://www.paytr.com/js/iframeResizer.min.js" onload="iFrameResize({},'#paytriframe')"></script>
            HTML);
    }

    public function fetchCheckout(string $token): CheckoutResult
    {
        $json = $this->statusQuery($token);

        if (($json['status'] ?? null) !== 'success') {
            $code = (string) ($json['err_no'] ?? 'unknown');
            if ($code === self::NOT_FOUND || ($json['status'] ?? null) === 'failed') {
                return new CheckoutResult(false, $token, null, null, null, null, 1, 'paytr:not_paid'); // not paid (yet)
            }

            throw new PaymentProviderError('PayTR status: '.($json['err_msg'] ?? $code), "paytr:{$code}", retryable: true, payload: $json);
        }

        // A test payment does not count on a live store; one already refunded at PayTR is not ours to keep.
        if (! $this->testMode && (string) ($json['test_mode'] ?? '0') === '1') {
            return new CheckoutResult(false, $token, null, null, null, null, 1, 'paytr:test_payment');
        }
        if (! empty($json['returns'])) {
            return new CheckoutResult(false, $token, null, null, null, null, 1, 'paytr:refunded');
        }

        try {
            $paid = Money::of(PaytrAmount::toMinor((string) ($json['payment_amount'] ?? '')), 'TRY');
            $fee = filled($json['kesinti_tutari'] ?? null) ? Money::of(PaytrAmount::toMinor((string) $json['kesinti_tutari']), 'TRY') : null;
        } catch (InvalidArgumentException $e) {
            // Never guess: a misread amount would look like a mismatch and refund the wrong sum. Reconcile asks again.
            throw new PaymentProviderError($e->getMessage(), 'paytr:amount', retryable: true, payload: $json);
        }

        return new CheckoutResult(true, $token, $paid, $token, $token, $fee, 1, null);
    }

    public function approveItem(string $transactionId): void
    {
        // The tenant's own store: PayTR pays the tenant directly, nothing to release.
    }

    public function refundItem(string $transactionId, Money $amount, string $ip): string
    {
        $lira = PaytrAmount::toTl($amount);
        $json = $this->post('/odeme/iade', [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $transactionId,
            'return_amount' => $lira,
            'paytr_token' => $this->hash($this->merchantId.$transactionId.$lira.$this->merchantSalt),
        ]);
        if (($json['status'] ?? null) !== 'success') {
            throw new PaymentProviderError('PayTR refund: '.($json['err_msg'] ?? 'unknown'), 'paytr:'.($json['err_no'] ?? 'unknown'), payload: $json);
        }

        return (string) ($json['reference_no'] ?? $transactionId);
    }

    /** What the "Bildirim URL" POST must carry in "hash". */
    public function notificationHash(string $oid, string $status, string $totalAmount): string
    {
        return $this->hash($oid.$this->merchantSalt.$status.$totalAmount);
    }

    /** @return array<string, mixed> */
    private function statusQuery(string $oid): array
    {
        return $this->post('/odeme/durum-sorgu', [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $oid,
            'paytr_token' => $this->hash($this->merchantId.$oid.$this->merchantSalt),
        ]);
    }

    private function hash(string $message): string
    {
        return base64_encode(hash_hmac('sha256', $message, $this->merchantKey, true));
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $fields): array
    {
        try {
            $response = Http::asForm()->timeout(30)->post($this->baseUrl.$path, $fields);
        } catch (ConnectionException $e) {
            throw new PaymentProviderError('PayTR unreachable: '.$e->getMessage(), 'paytr:network', retryable: true);
        }
        if ($response->serverError()) {
            throw new PaymentProviderError('PayTR '.$response->status(), 'paytr:http_'.$response->status(), retryable: true);
        }

        return (array) $response->json();
    }
}
