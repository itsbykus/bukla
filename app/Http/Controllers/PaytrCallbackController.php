<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\OrderLocator;
use App\Payments\PaymentGateways;
use App\Payments\Paytr\PaytrGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * PayTR's "Bildirim URL" (dev.paytr.com, iFrame step 2). The hash proves PayTR sent it, but the
 * result is still read from the status query (CompleteCheckout); never final, so a late or early
 * notification cannot fail an order. PayTR keeps retrying until the body is exactly "OK".
 */
final class PaytrCallbackController
{
    public function __invoke(Request $request, OrderLocator $locator, PaymentGateways $gateways, CompleteCheckout $complete, CurrentTenant $current): Response
    {
        $oid = $request->string('merchant_oid')->toString();
        $found = $locator->byId($oid);
        if ($found === null) {
            Log::warning('paytr.unknown_order', ['merchant_oid' => mb_substr($oid, 0, 64)]);

            return $this->ok();
        }
        [$tenant, $orderId] = $found;

        return $current->run($tenant, function () use ($request, $gateways, $complete, $orderId) {
            $order = Order::query()->findOrFail($orderId);
            $gateway = $order->provider_account === 'own' ? $gateways->forOrder($order) : null;
            $expected = $gateway instanceof PaytrGateway ? $gateway->notificationHash(
                $order->id, $request->string('status')->toString(), $request->string('total_amount')->toString(),
            ) : null;
            if ($expected === null || ! hash_equals($expected, $request->string('hash')->toString())) {
                return response('bad hash', 400);
            }

            $complete->handle($order, final: false);

            return $this->ok();
        });
    }

    private function ok(): Response
    {
        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }
}
