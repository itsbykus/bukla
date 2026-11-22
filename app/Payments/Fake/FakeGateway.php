<?php

namespace App\Payments\Fake;

use App\Enums\BillingInterval;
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

/**
 * In-memory provider for tests and for local development without iyzico keys
 * (PAYMENT_DRIVER=fake). Records every call; results are set with settle()/settleSubscription().
 * Its payment page posts token + outcome to the callback like the real form would.
 */
class FakeGateway implements PaymentGateway, SubscriptionGateway
{
    /** @var list<array{0: string, 1: array<int, mixed>}> */
    public array $calls = [];

    private int $sequence = 0;

    /** @var array<string, CheckoutRequest> */
    private array $checkouts = [];

    /** @var array<string, CheckoutResult> */
    private array $results = [];

    /** @var array<string, SubscriptionInfo> */
    private array $subscriptions = [];

    /** @var array<string, array{code: string, retryable: bool}> */
    private array $failures = [];

    public function failNext(string $method, string $code = 'fake', bool $retryable = false): void
    {
        $this->failures[$method] = ['code' => $code, 'retryable' => $retryable];
    }

    /** Sets what fetchCheckout() returns for a token (defaults: the requested amount, approved). */
    public function settle(string $token, bool $paid, ?Money $paidAmount = null, int $fraudStatus = 1, ?string $basketId = null): void
    {
        $request = $this->checkouts[$token] ?? null;
        $this->results[$token] = new CheckoutResult(
            paid: $paid && $fraudStatus === 1,
            basketId: $basketId ?? $request?->orderId ?? '',
            paidAmount: $paid ? ($paidAmount ?? $request?->amount) : null,
            paymentId: $paid ? "pay-{$token}" : null,
            transactionId: $paid ? "trx-{$token}" : null,
            providerFee: $paid && $request ? $request->amount->percentage(299) : null,
            fraudStatus: $fraudStatus,
            failureReason: $paid ? null : 'Kart reddedildi',
        );
    }

    public function settleSubscription(string $token, string $status = 'ACTIVE', ?CarbonImmutable $endsAt = null): void
    {
        $this->subscriptions[$token] = new SubscriptionInfo("sub-{$token}", "cus-{$token}", $status, CarbonImmutable::now(), $endsAt);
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

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        $this->record(__FUNCTION__, func_get_args());
        $token = 'fake-'.(++$this->sequence);
        $this->checkouts[$token] = $request;

        return new CheckoutSession($token, view('payments.fake-checkout', [
            'token' => $token,
            'callbackUrl' => $request->callbackUrl,
            'amount' => $request->amount,
        ])->render());
    }

    public function fetchCheckout(string $token): CheckoutResult
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->results[$token] ?? new CheckoutResult(false, $this->checkouts[$token]->orderId ?? '', null, null, null, null, 1, 'Ödeme tamamlanmadı');
    }

    public function approveItem(string $transactionId): void
    {
        $this->record(__FUNCTION__, func_get_args());
    }

    public function refundItem(string $transactionId, Money $amount, string $ip): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'ref-'.(++$this->sequence);
    }

    public function createProduct(string $name): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'prod-'.(++$this->sequence);
    }

    public function createPricingPlan(string $productRef, string $name, Money $price, BillingInterval $interval): string
    {
        $this->record(__FUNCTION__, func_get_args());

        return 'plan-'.(++$this->sequence);
    }

    public function startSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession
    {
        $this->record(__FUNCTION__, func_get_args());
        $token = 'fsub-'.(++$this->sequence);

        return new CheckoutSession($token, view('payments.fake-checkout', [
            'token' => $token,
            'callbackUrl' => $request->callbackUrl,
            'amount' => null,
        ])->render());
    }

    public function fetchSubscriptionCheckout(string $token): SubscriptionInfo
    {
        $this->record(__FUNCTION__, func_get_args());

        return $this->subscriptions[$token] ?? new SubscriptionInfo('', null, 'CANCELED', null, null);
    }

    public function getSubscription(string $ref): SubscriptionInfo
    {
        $this->record(__FUNCTION__, func_get_args());

        foreach ($this->subscriptions as $info) {
            if ($info->ref === $ref) {
                return $info;
            }
        }

        return new SubscriptionInfo($ref, null, 'ACTIVE', null, null);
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

        return new CheckoutSession('fcard-'.(++$this->sequence), view('payments.fake-checkout', [
            'token' => 'fcard-'.$this->sequence, 'callbackUrl' => $callbackUrl, 'amount' => null,
        ])->render());
    }

    /** Calls made to one method, newest last. */
    public function callsTo(string $method): array
    {
        return array_values(array_map(fn ($c) => $c[1], array_filter($this->calls, fn ($c) => $c[0] === $method)));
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
