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
        public string $subMerchantKey,
        public Money $subMerchantPrice,
        public Buyer $buyer,
        public string $callbackUrl,
    ) {}
}
