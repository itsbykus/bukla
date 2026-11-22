<?php

namespace App\Payments\Data;

/** formHtml is embedded in our page; pageUrl is the provider's hosted page, if any. */
final readonly class CheckoutSession
{
    public function __construct(
        public string $token,
        public string $formHtml,
        public ?string $pageUrl = null,
    ) {}
}
