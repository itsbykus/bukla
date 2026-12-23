<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\OrderLocator;
use App\Payments\PaymentProviderError;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * PayTR sends the customer to merchant_ok_url / merchant_fail_url without any data (dev.paytr.com), often
 * inside its iframe. The result is read from PayTR's status query; "ok" never fails an order (PayTR may
 * not have it yet, the callback finishes it), "fail" does. The page then sends the top window home.
 */
final class PaytrReturnController
{
    public function __invoke(string $order, string $result, OrderLocator $locator, CompleteCheckout $complete, CurrentTenant $current): Response|RedirectResponse
    {
        $found = $locator->byId($order);
        if ($found === null) {
            return redirect('/', 303);
        }
        [$tenant, $orderId] = $found;

        try {
            $current->run($tenant, fn () => $complete->handle(Order::query()->findOrFail($orderId), final: $result === 'fail'));
        } catch (PaymentProviderError $e) {
            report($e); // the page says "checking", the callback or reconcile finishes it
        }

        return response()->view('payments.paytr-return', ['url' => route('public.bio', ['slug' => $tenant->slug, 'odeme' => $orderId])]);
    }
}
