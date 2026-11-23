<?php

namespace App\Payments\Data;

use App\Support\Money;

final readonly class CheckoutRequest
{
    public function __construct(
        public string $orderId,
        public Money $amount,
        public string $itemId,
        public string $itemName,
        /** null for an order on the tenant's own account (no marketplace split) */
        public ?string $subMerchantKey,
        public ?Money $subMerchantPrice,
        public Buyer $buyer,
        public string $callbackUrl,
    ) {}
}
