<?php

namespace App\Http\Controllers;

use App\Billing\CompleteSubscription;
use App\Billing\SubscriptionLocator;
use App\Enums\SubscriptionStatus;
use App\Filament\Esnaf\Pages\MyPlan;
use App\Models\Subscription;
use App\Payments\Fake\FakeGateway;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Back from the provider's subscription (or card update) form. Activates a new subscription;
 * after a card update on a past due one, retries the failed renewal at once.
 */
final class SubscriptionReturnController
{
    public function __invoke(Request $request, SubscriptionLocator $locator, CompleteSubscription $complete, SubscriptionGateway $gateway, CurrentTenant $current): RedirectResponse
    {
        $token = $request->string('token')->toString();
        $found = $locator->byToken($token);
        if ($found === null) {
            return redirect('/', 303);
        }
        [$tenant, $id] = $found;

        // Local development without keys: the fake form's buttons decide the outcome.
        if ($gateway instanceof FakeGateway && $request->filled('outcome') && app()->environment('local', 'testing')) {
            $gateway->settleSubscription($token, $request->input('outcome') === 'paid' ? 'ACTIVE' : 'CANCELED');
        }

        $current->run($tenant, function () use ($id, $complete, $gateway) {
            try {
                $subscription = $complete->handle(Subscription::query()->findOrFail($id));
            } catch (PaymentProviderError $e) {
                report($e); // still pending; the page shows the current state

                return;
            }
            if ($subscription->status === SubscriptionStatus::PastDue && $subscription->last_failed_order_ref) {
                try {
                    $gateway->retryPayment($subscription->last_failed_order_ref);
                    $subscription->update(['last_retry_at' => now()]);
                } catch (PaymentProviderError) {
                    // The daily job retries again.
                }
            }
        });

        return redirect(MyPlan::getUrl(panel: 'esnaf', tenant: $tenant), 303);
    }
}
