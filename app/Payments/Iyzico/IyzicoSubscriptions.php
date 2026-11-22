<?php

namespace App\Payments\Iyzico;

use App\Enums\BillingInterval;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubscriptionCheckoutRequest;
use App\Payments\Data\SubscriptionInfo;
use App\Payments\SubscriptionGateway;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * iyzico Subscription API (/v2/subscription/…, a paid add-on on the merchant account).
 * Payloads come under "data". Paths: plan docs/superpowers/plans/2026-11-22-faz-03-odeme.md Task 9.
 */
final class IyzicoSubscriptions implements SubscriptionGateway
{
    public function __construct(private readonly IyzicoClient $client) {}

    public static function fromConfig(): self
    {
        return new self(IyzicoClient::fromConfig());
    }

    public function createProduct(string $name): string
    {
        return (string) $this->client->post('/v2/subscription/products', ['locale' => 'tr', 'name' => $name])['data']['referenceCode'];
    }

    public function createPricingPlan(string $productRef, string $name, Money $price, BillingInterval $interval): string
    {
        $response = $this->client->post("/v2/subscription/products/{$productRef}/pricing-plans", [
            'locale' => 'tr',
            'name' => $name,
            'price' => IyzicoAmount::fromMinor($price->amount),
            'currencyCode' => $price->currency,
            'paymentInterval' => $interval === BillingInterval::Yearly ? 'YEARLY' : 'MONTHLY',
            'paymentIntervalCount' => 1,
            'planPaymentType' => 'RECURRING',
        ]);

        return (string) $response['data']['referenceCode'];
    }

    public function startSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession
    {
        $c = $request->customer;
        $address = ['contactName' => "{$c->name} {$c->surname}", 'city' => $c->city, 'country' => 'Turkey', 'address' => $c->address];

        $response = $this->client->post('/v2/subscription/checkoutform/initialize', [
            'locale' => 'tr',
            'callbackUrl' => $request->callbackUrl,
            'pricingPlanReferenceCode' => $request->pricingPlanRef,
            'subscriptionInitialStatus' => 'ACTIVE',
            'customer' => [
                'name' => $c->name,
                'surname' => $c->surname,
                'email' => $c->email,
                'gsmNumber' => $c->gsmNumber,
                'identityNumber' => $c->identityNumber,
                'billingAddress' => $address,
                'shippingAddress' => $address,
            ],
        ]);

        return $this->session($response);
    }

    public function fetchSubscriptionCheckout(string $token): SubscriptionInfo
    {
        return $this->info($this->client->get('/v2/subscription/checkoutform/'.rawurlencode($token))['data'] ?? []);
    }

    public function getSubscription(string $ref): SubscriptionInfo
    {
        return $this->info($this->client->get('/v2/subscription/subscriptions/'.rawurlencode($ref))['data'] ?? []);
    }

    public function cancelSubscription(string $ref): void
    {
        $this->client->post('/v2/subscription/subscriptions/'.rawurlencode($ref).'/cancel', ['locale' => 'tr']);
    }

    public function retryPayment(string $orderRef): void
    {
        $this->client->post('/v2/subscription/operation/retry', ['locale' => 'tr', 'referenceCode' => $orderRef]);
    }

    public function changePlan(string $ref, string $newPlanRef): void
    {
        $this->client->post('/v2/subscription/subscriptions/'.rawurlencode($ref).'/upgrade', [
            'locale' => 'tr',
            'upgradePeriod' => 'NOW',
            'newPricingPlanReferenceCode' => $newPlanRef,
            'useTrial' => false,
            'resetRecurrenceCount' => true,
        ]);
    }

    public function startCardUpdate(string $customerRef, string $subscriptionRef, string $callbackUrl): CheckoutSession
    {
        return $this->session($this->client->post('/v2/subscription/card-update/checkoutform/initialize', [
            'locale' => 'tr',
            'callbackUrl' => $callbackUrl,
            'customerReferenceCode' => $customerRef,
            'subscriptionReferenceCode' => $subscriptionRef,
        ]));
    }

    private function session(array $response): CheckoutSession
    {
        $content = (string) ($response['checkoutFormContent'] ?? $response['data']['checkoutFormContent'] ?? '');
        $token = (string) ($response['token'] ?? $response['data']['token'] ?? '');
        $decoded = base64_decode($content, true);

        return new CheckoutSession($token, $decoded !== false && str_contains($decoded, '<') ? $decoded : $content);
    }

    private function info(array $data): SubscriptionInfo
    {
        return new SubscriptionInfo(
            ref: (string) ($data['referenceCode'] ?? ''),
            customerRef: isset($data['customerReferenceCode']) ? (string) $data['customerReferenceCode'] : null,
            status: (string) ($data['subscriptionStatus'] ?? 'UNKNOWN'),
            startedAt: self::date($data['startDate'] ?? null),
            endsAt: self::date($data['endDate'] ?? null),
        );
    }

    /** iyzico sends epoch milliseconds; tolerate ISO strings too. */
    private static function date(mixed $value): ?CarbonImmutable
    {
        return match (true) {
            is_int($value), is_float($value) => CarbonImmutable::createFromTimestampMs((int) $value, 'UTC'),
            is_string($value) && $value !== '' => CarbonImmutable::parse($value),
            default => null,
        };
    }
}
