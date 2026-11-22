<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\OrderLocator;
use App\Payments\Fake\FakeGateway;
use App\Payments\PaymentGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The customer's browser comes back here from the payment form (iyzico posts "token").
 * The result is fetched from the provider, then the customer lands on the tenant's page,
 * where the booking sheet shows the outcome.
 */
final class PaymentReturnController
{
    public function __invoke(Request $request, OrderLocator $locator, CompleteCheckout $complete, PaymentGateway $gateway, CurrentTenant $current): RedirectResponse
    {
        $token = $request->string('token')->toString();
        $found = $locator->byToken($token);
        if ($found === null) {
            return redirect('/', 303);
        }
        [$tenant, $orderId] = $found;

        // Local development without keys: the fake form's buttons decide the outcome.
        if ($gateway instanceof FakeGateway && $request->filled('outcome')) {
            $gateway->settle($token, paid: $request->input('outcome') === 'paid');
        }

        $current->run($tenant, fn () => $complete->handle(Order::query()->findOrFail($orderId)));

        return redirect("/{$tenant->slug}?odeme={$orderId}", 303);
    }
}
