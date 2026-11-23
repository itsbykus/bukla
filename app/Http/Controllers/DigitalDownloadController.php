<?php

namespace App\Http\Controllers;

use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Models\Offer;
use App\Models\Order;
use App\Payments\Checkout\OrderLocator;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a bought digital file through a signed, time-limited link (spec §7 step 6, §13).
 * The link carries no tenant, so the order's tenant is found with the narrow locator and the
 * rest runs inside that tenant. A refunded order's link stops working (410).
 */
final class DigitalDownloadController
{
    public function __invoke(string $order, OrderLocator $locator, CurrentTenant $current): StreamedResponse
    {
        [$tenant, $orderId] = $locator->byId($order) ?? abort(404);

        return $current->run($tenant, function () use ($orderId) {
            $order = Order::query()->with('offer')->findOrFail($orderId);
            abort_unless(in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true), 410);
            abort_unless($order->offer->type === OfferType::Digital && $order->offer->file_path, 404);
            // Never outside the order's own tenant folder, whatever the row says.
            abort_unless(Offer::ownsFilePath($order->tenant_id, $order->offer->file_path), 404);

            $disk = Storage::disk(config('bukla.digital_disk'));
            abort_unless($disk->exists($order->offer->file_path), 404);

            return $disk->download($order->offer->file_path, $order->offer->file_name);
        });
    }
}
