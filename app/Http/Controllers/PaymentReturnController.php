<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\OrderLocator;
use App\Payments\Fake\FakeGateway;
use App\Payments\PaymentGateways;
use App\Payments\PaymentProviderError;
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
    public function __invoke(Request $request, OrderLocator $locator, CompleteCheckout $complete, PaymentGateways $gateways, CurrentTenant $current): RedirectResponse
    {
        $token = $request->string('token')->toString();
        $found = $locator->byToken($token);
        if ($found === null) {
            return redirect('/', 303);
        }
        [$tenant, $orderId] = $found;

        // Local development without keys: the fake form's buttons decide the outcome (never elsewhere).
        $gateway = $current->run($tenant, fn () => $gateways->forOrder(Order::query()->findOrFail($orderId)));
        if ($gateway instanceof FakeGateway && $request->filled('outcome') && app()->environment('local', 'testing')) {
            $gateway->settle($token, paid: $request->input('outcome') === 'paid');
        }

        try {
            $current->run($tenant, fn () => $complete->handle(Order::query()->findOrFail($orderId)));
        } catch (PaymentProviderError $e) {
            // The provider did not answer: the page says "checking", reconcile finishes it.
            report($e);
        }

        return redirect(route('public.bio', ['slug' => $tenant->slug, 'odeme' => $orderId]), 303);
    }
}
