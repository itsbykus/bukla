<?php

namespace App\Payments\Fake;

use App\Enums\BillingInterval;
use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutResult;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubMerchant;
use App\Payments\Data\SubscriptionCheckoutRequest;
use App\Payments\Data\SubscriptionInfo;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Provider stand-in for tests and for local development without iyzico keys
 * (PAYMENT_DRIVER=fake). Records every call; results are set with settle()/settleSubscription().
 * Checkouts and results live in the cache so they survive between requests in a real browser.
 * Its payment page posts token + outcome to the callback like the real form would.
 */
class FakeGateway implements PaymentGateway, SubscriptionGateway
{
    /** @var list<array{0: string, 1: array<int, mixed>}> */
    public array $calls = [];

    /** @var array<string, array{code: string, retryable: bool}> */
    private array $failures = [];

    public function failNext(string $method, string $code = 'fake', bool $retryable = false): void
    {
        $this->failures[$method] = ['code' => $code, 'retryable' => $retryable];
    }

    /** Sets what fetchCheckout() returns for a token (defaults: the requested amount, approved). */
    public function settle(string $token, bool $paid, ?Money $paidAmount = null, int $fraudStatus = 1, ?string $basketId = null): void
    {
        $request = $this->load('checkout', $token);
        $this->store('result', $token, new CheckoutResult(
            paid: $paid && $fraudStatus === 1,
            basketId: $basketId ?? $request?->orderId ?? '',
            paidAmount: $paid ? ($paidAmount ?? $request?->amount) : null,
            paymentId: $paid ? "pay-{$token}" : null,
            transactionId: $paid ? "trx-{$token}" : null,
            providerFee: $paid && $request ? $request->amount->percentage(299) : null,
            fraudStatus: $fraudStatus,
            failureReason: $paid ? null : 'Kart reddedildi',
        ));
    }

    public function settleSubscription(string $token, string $status = 'ACTIVE', ?CarbonImmutable $endsAt = null): void
    {
        $this->store('subscription', $token, new SubscriptionInfo("sub-{$token}", "cus-{$token}", $status, CarbonImmutable::now(), $endsAt));
        $this->store('subscription-ref', "sub-{$token}", $token);
    }

    public function registerSubMerchant(SubMerchant $merchant): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'sm-'.$merchant->externalId;
    }

    public function updateSubMerchant(SubMerchant $merchant, string $key): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function verifyCredentials(): bool
    {
        try {
            $this->record(__FUNCTION__, []);
        } catch (PaymentProviderError) {
            return false;
        }

        return true;
    }

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        $this->record(__FUNCTION__, func_get_args());
        $token = $this->newRef('fake');
        $this->store('checkout', $token, $request);

        return new CheckoutSession($token, view('payments.fake-checkout', [
            'token' => $token,
            'callbackUrl' => $request->callbackUrl,
            'amount' => $request->amount,
        ])->render());
    }

    public function fetchCheckout(string $token): CheckoutResult
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->load('result', $token)
            ?? new CheckoutResult(false, $this->load('checkout', $token)->orderId ?? '', null, null, null, null, 1, 'Ödeme tamamlanmadı');
    }

    public function approveItem(string $transactionId): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function refundItem(string $transactionId, Money $amount, string $ip): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->newRef('ref');
    }

    public function createProduct(string $name): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->newRef('prod');
    }

    public function createPricingPlan(string $productRef, string $name, Money $price, BillingInterval $interval): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->newRef('plan');
    }

    public function startSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession
    {
        $this->record(__FUNCTION__, func_get_args());
        $token = $this->newRef('fsub');

        return new CheckoutSession($token, view('payments.fake-checkout', [
            'token' => $token,
            'callbackUrl' => $request->callbackUrl,
            'amount' => null,
        ])->render());
    }

    public function fetchSubscriptionCheckout(string $token): SubscriptionInfo
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->load('subscription', $token) ?? new SubscriptionInfo('', null, 'CANCELED', null, null);
    }

    public function getSubscription(string $ref): SubscriptionInfo
    {
        $this->record(__FUNCTION__, func_get_args());

        $token = $this->load('subscription-ref', $ref);

        return ($token ? $this->load('subscription', $token) : null) ?? new SubscriptionInfo($ref, null, 'ACTIVE', null, null);
    }

    public function cancelSubscription(string $ref): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function retryPayment(string $orderRef): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function changePlan(string $ref, string $newPlanRef): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function startCardUpdate(string $customerRef, string $subscriptionRef, string $callbackUrl): CheckoutSession
    {
        $this->record(__FUNCTION__, func_get_args());

        $token = $this->newRef('fcard');

        return new CheckoutSession($token, view('payments.fake-checkout', [
            'token' => $token, 'callbackUrl' => $callbackUrl, 'amount' => null,
        ])->render());
    }

    /** Calls made to one method, newest last. */
    public function callsTo(string $method): array
    {
        return array_values(array_map(fn ($c) => $c[1], array_filter($this->calls, fn ($c) => $c[0] === $method)));
    }

    private function newRef(string $prefix): string
    {
        return $prefix.'-'.Str::lower(Str::random(16));
    }

    /** Classes our cached values may contain; the cache itself refuses objects (cache.serializable_classes). */
    private const STORED_CLASSES = [
        CheckoutRequest::class, CheckoutResult::class, SubscriptionInfo::class, Buyer::class, Money::class,
        CarbonImmutable::class, DateTimeZone::class,
    ];

    private function store(string $kind, string $key, mixed $value): void
    {
        Cache::forever("fake-gateway:{$kind}:{$key}", serialize($value));
    }

    private function load(string $kind, string $key): mixed
    {
        $raw = Cache::get("fake-gateway:{$kind}:{$key}");

        return is_string($raw) ? unserialize($raw, ['allowed_classes' => self::STORED_CLASSES]) : null;
    }

    private function record(string $method, array $args): void
    {
        if (isset($this->failures[$method])) {
            ['code' => $code, 'retryable' => $retryable] = $this->failures[$method];
            unset($this->failures[$method]);

            throw new PaymentProviderError("Fake provider refused {$method}", $code, $retryable);
        }

        $this->calls[] = [$method, $args];
    }
}
