<?php

namespace App\Payments\Checkout;

use App\Billing\Entitlements;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Models\TenantProfile;
use App\Payments\CommissionSplit;
use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutSession;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Payments\ReleaseExpiredHolds;

/**
 * Turns a held (pending_payment) appointment into a pending order with the accepted texts and
 * the commission split, then opens the provider's payment form. If the provider cannot open
 * the form, the hold is released at once so the time is free again.
 */
final class StartCheckout
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly Entitlements $entitlements,
        private readonly ReleaseExpiredHolds $releaseHolds,
    ) {}

    /** @return array{order: Order, session: CheckoutSession} */
    public function handle(Appointment $appointment, string $consentText, string $ip): array
    {
        $offer = $appointment->offer;
        $tenant = $offer->tenant;
        $amount = $offer->amountDueNow();
        $bps = $this->entitlements->commissionBps($tenant);
        $split = CommissionSplit::of($amount, $bps);

        $order = Order::create([
            'offer_id' => $offer->id,
            'appointment_id' => $appointment->id,
            'customer_id' => $appointment->customer_id,
            'amount_minor' => $amount->amount,
            'total_minor' => $offer->price_minor,
            'currency' => $amount->currency,
            'commission_bps' => $bps,
            'commission_minor' => $split->commission->amount,
            'to_tenant_minor' => $split->toTenant->amount,
            'provider' => (string) config('payments.driver'),
            'consent_version' => (string) config('payments.consent_version'),
            'consent_text' => $consentText,
            'consented_at' => now(),
            'consent_ip' => $ip,
        ]);

        try {
            $session = $this->gateway->startCheckout(new CheckoutRequest(
                orderId: $order->id,
                amount: $amount,
                itemId: "offer-{$offer->id}",
                itemName: $offer->name,
                subMerchantKey: (string) PayoutProfile::query()->value('provider_key'),
                subMerchantPrice: $split->toTenant,
                buyer: $this->buyer($appointment, $ip),
                callbackUrl: route('payment.return'),
            ));
        } catch (PaymentProviderError $e) {
            $this->releaseHolds->release($appointment, OrderStatus::Failed, "provider:{$e->providerCode}");

            throw $e;
        }

        $order->update(['provider_token' => $session->token]);

        return ['order' => $order, 'session' => $session];
    }

    /** Placeholders where we do not ask the customer (plan Global Constraints, "Alıcı alanları"). */
    private function buyer(Appointment $appointment, string $ip): Buyer
    {
        $customer = $appointment->customer;
        $parts = preg_split('/\s+/', trim((string) ($appointment->booked_name ?: $customer->name))) ?: [];
        $surname = count($parts) > 1 ? array_pop($parts) : ($parts[0] ?? '-');
        $name = $parts !== [] ? implode(' ', $parts) : $surname;

        return new Buyer(
            id: (string) $customer->id,
            name: $name,
            surname: $surname,
            email: $customer->email ?: 'noreply@'.config('bukla.app_domain'),
            gsmNumber: $customer->phone,
            address: TenantProfile::query()->value('address') ?: $appointment->offer->tenant->name,
            ip: $ip,
        );
    }
}
