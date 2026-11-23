<?php

namespace App\Payments;

use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutResult;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubMerchant;
use App\Support\Money;

/**
 * Marketplace payments, independent of the provider (spec §10). iyzico is the first driver;
 * the rest of the app only sees this interface. Every method may throw PaymentProviderError.
 */
interface PaymentGateway
{
    /** Registers the tenant as a sub-merchant and returns the provider's key for it. */
    public function registerSubMerchant(SubMerchant $merchant): string;

    public function updateSubMerchant(SubMerchant $merchant, string $key): void;

    /** Opens a hosted payment form for one item, split between platform and sub-merchant. */
    /** Whether the keys work (a cheap authenticated call); false, never an exception, when they do not. */
    public function verifyCredentials(): bool;

    public function startCheckout(CheckoutRequest $request): CheckoutSession;

    /** The authoritative result of a checkout; never trust what the browser or a webhook says. */
    public function fetchCheckout(string $token): CheckoutResult;

    /** Releases the sub-merchant's share from the provider pool for transfer. */
    public function approveItem(string $transactionId): void;

    /** Refunds part or all of one item; returns the provider's reference. */
    public function refundItem(string $transactionId, Money $amount, string $ip): string;
}
