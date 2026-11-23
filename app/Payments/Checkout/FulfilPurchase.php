<?php

namespace App\Payments\Checkout;

use App\Enums\OfferType;
use App\Mail\DigitalDelivery;
use App\Models\CustomerPackage;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Hands over what a paid order without an appointment bought (Faz 4): a package opens its
 * session balance; a file is e-mailed when the customer gave an address (WhatsApp in Faz 5).
 * Runs inside CompleteCheckout's locked transaction, once per order as it turns paid.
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

        if ($offer->type === OfferType::Digital && filled($order->customer->email)) {
            // Queued after commit: a rolled-back payment never sends a link.
            Mail::to($order->customer->email)->queue(new DigitalDelivery($order, $offer->tenant));
        }
    }
}
