<?php

namespace App\Payments\Checkout;

use App\Enums\OfferType;
use App\Models\CustomerPackage;
use App\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Hands over what a paid order without an appointment bought (Faz 4): a package opens its
 * session balance. Runs inside CompleteCheckout's locked transaction and is safe to repeat.
 */
final class FulfilPurchase
{
    public function handle(Order $order): void
    {
        $offer = $order->offer;

        if ($offer->type === OfferType::Package) {
            CustomerPackage::query()->firstOrCreate(['order_id' => $order->id], [
                'customer_id' => $order->customer_id,
                'offer_id' => $offer->id,
                'sessions_total' => $offer->session_count,
                'expires_at' => $offer->validityEndsFrom(CarbonImmutable::parse($order->paid_at)),
            ]);
        }
    }
}
