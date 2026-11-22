<?php

namespace App\Payments;

use App\Enums\BillingInterval;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubscriptionCheckoutRequest;
use App\Payments\Data\SubscriptionInfo;
use App\Support\Money;

/**
 * Platform billing (the tenant's own Bukla plan). The provider stores the card and charges
 * renewals; the app follows the state through webhooks and daily checks.
 */
interface SubscriptionGateway
{
    public function createProduct(string $name): string;

    public function createPricingPlan(string $productRef, string $name, Money $price, BillingInterval $interval): string;

    public function startSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession;

    public function fetchSubscriptionCheckout(string $token): SubscriptionInfo;

    public function getSubscription(string $ref): SubscriptionInfo;

    public function cancelSubscription(string $ref): void;

    public function retryPayment(string $orderRef): void;

    public function changePlan(string $ref, string $newPlanRef): void;

    public function startCardUpdate(string $customerRef, string $subscriptionRef, string $callbackUrl): CheckoutSession;
}
