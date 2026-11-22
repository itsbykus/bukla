<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\Checkout\CompleteCheckout;
use App\Payments\Checkout\OrderLocator;
use App\Payments\Iyzico\WebhookSignature;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * iyzico server-to-server notifications. The body is only a hint: payment state is always
 * fetched from the API (CompleteCheckout). Signed when iyzico enables X-IYZ-SIGNATURE-V3.
 * Unknown tokens get 200 so iyzico stops retrying.
 */
final class IyzicoWebhookController
{
    public function __invoke(Request $request, OrderLocator $locator, CompleteCheckout $complete, CurrentTenant $current): Response
    {
        $payload = $request->json()->all();
        $isSubscription = isset($payload['subscriptionReferenceCode']);

        if (! $this->signatureAccepted($request, $payload, $isSubscription)) {
            return response('', 401);
        }

        if ($isSubscription) {
            Log::info('payments.webhook.subscription', ['ref' => $payload['subscriptionReferenceCode'], 'event' => $payload['iyziEventType'] ?? null]);

            return response('', 200); // handled from Task 10 (HandleSubscriptionEvent)
        }

        $found = $locator->byToken(isset($payload['token']) ? (string) $payload['token'] : null);
        if ($found !== null) {
            [$tenant, $orderId] = $found;
            $current->run($tenant, fn () => $complete->handle(Order::query()->findOrFail($orderId)));
        }

        return response('', 200);
    }

    private function signatureAccepted(Request $request, array $payload, bool $isSubscription): bool
    {
        $header = (string) $request->header('X-IYZ-SIGNATURE-V3', '');
        if ($header === '') {
            return ! config('payments.iyzico.webhook_signature_required');
        }

        $secret = (string) config('payments.iyzico.secret_key');

        return $isSubscription
            ? WebhookSignature::verifySubscription($payload, (string) config('payments.iyzico.merchant_id'), $secret, $header)
            : WebhookSignature::verifyHpp($payload, $secret, $header);
    }
}
