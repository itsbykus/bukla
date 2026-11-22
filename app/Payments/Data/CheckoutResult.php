<?php

namespace App\Payments\Data;

use App\Support\Money;

/** fraudStatus: 1 approved, 0 under review, -1 rejected. */
final readonly class CheckoutResult
{
    public function __construct(
        public bool $paid,
        public string $basketId,
        public ?Money $paidAmount,
        public ?string $paymentId,
        public ?string $transactionId,
        public ?Money $providerFee,
        public int $fraudStatus,
        public ?string $failureReason,
    ) {}
}
