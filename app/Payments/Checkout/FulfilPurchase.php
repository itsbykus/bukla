<?php

namespace App\Payments\Checkout;

use App\Enums\OfferType;
use App\Mail\DigitalDelivery;
use App\Memberships\MembershipPeriods;
use App\Messaging\CustomerMessenger;
use App\Messaging\MessageKind;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Panel\PanelNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Hands over what a paid order without an appointment bought (Faz 4): a package opens its
 * session balance; a membership opens its next month (Faz 7); a file is e-mailed when the customer gave an address (WhatsApp in Faz 5).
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

        if ($offer->type === OfferType::Membership && ! CustomerPackage::query()->where('order_id', $order->id)->exists()) {
            [$startsAt, $expiresAt] = app(MembershipPeriods::class)->next($offer, $order->customer, CarbonImmutable::parse($order->paid_at));
            CustomerPackage::query()->create([
                'customer_id' => $order->customer_id, 'offer_id' => $offer->id, 'order_id' => $order->id,
                'sessions_total' => $offer->session_count, 'starts_at' => $startsAt, 'expires_at' => $expiresAt,
            ]);
        }

        if ($offer->type === OfferType::Digital) {
            // Both queued after commit: a rolled-back payment never sends a link.
            CustomerMessenger::dispatch(MessageKind::Digital, $order->customer, [
                (string) $order->customer->name, $offer->tenant->name, $offer->name, $order->downloadUrl(),
            ], order: $order, dedupeKey: "digital:{$order->id}");
            if (filled($order->customer->email)) {
                Mail::to($order->customer->email)->locale($offer->tenant->locale)->queue(new DigitalDelivery($order, $offer->tenant));
            }
        }

        PanelNotifier::sale($order); // queued after commit, like the messages above
    }
}
