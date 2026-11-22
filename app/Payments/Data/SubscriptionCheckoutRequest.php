<?php

namespace App\Payments\Data;

final readonly class SubscriptionCheckoutRequest
{
    public function __construct(
        public string $pricingPlanRef,
        public string $callbackUrl,
        public BillingCustomer $customer,
    ) {}
}
