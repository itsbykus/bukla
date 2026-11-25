<?php

namespace App\Payments\Checkout;

use App\Billing\Entitlements;
use App\Enums\OrderStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PayoutProfile;
use App\Models\TenantProfile;
use App\Payments\CommissionSplit;
use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutSession;
use App\Payments\PaymentGateways;
use App\Payments\PaymentProviderError;
use App\Payments\ReleaseExpiredHolds;

/**
 * Turns a held (pending_payment) appointment, or a package/digital purchase (Faz 4), into a pending order with the accepted texts and
 * the commission split, then opens the provider's payment form. If the provider cannot open
 * the form, the hold is released at once so the time is free again.
 */
final class StartCheckout
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly Entitlements $entitlements,
        private readonly ReleaseExpiredHolds $releaseHolds,
        private readonly ConsentDocuments $documents,
    ) {}

    /** @return array{order: Order, session: CheckoutSession} */
    public function handle(Appointment $appointment, string $consentText, string $ip): array
    {
        return $this->open(
            $appointment->offer,
            $appointment->customer,
            (string) ($appointment->booked_name ?: $appointment->customer->name),
            $consentText,
            $ip,
            $appointment,
        );
    }

    /**
     * A package or digital file (Faz 4): no appointment, no hold, the full price now.
     *
     * @return array{order: Order, session: CheckoutSession}
     */
    public function forPurchase(Offer $offer, Customer $customer, string $consentText, string $ip): array
    {
        return $this->open($offer, $customer, (string) $customer->name, $consentText, $ip);
    }

    /** @return array{order: Order, session: CheckoutSession} */
    private function open(Offer $offer, Customer $customer, string $buyerName, string $consentText, string $ip, ?Appointment $appointment = null): array
    {
        $tenant = $offer->tenant;
        $amount = $offer->amountDueNow();
        [$gateway, $account, $ownAccount] = $this->gateways->forTenant($tenant);
        $bps = $this->entitlements->commissionBps($tenant, ownProvider: $account === 'own');
        $split = CommissionSplit::of($amount, $bps);

        $order = Order::create([
            'offer_id' => $offer->id,
            'appointment_id' => $appointment?->id,
            'customer_id' => $customer->id,
            'amount_minor' => $amount->amount,
            'total_minor' => $offer->price_minor,
            'currency' => $amount->currency,
            'commission_bps' => $bps,
            'commission_minor' => $split->commission->amount,
            'to_tenant_minor' => $split->toTenant->amount,
            'provider' => $ownAccount->provider ?? (string) config('payments.driver'),
            'provider_account' => $account,
            'payment_account_id' => $ownAccount?->id,
            'consent_version' => $this->documents->version(),
            'consent_text' => $consentText,
            'consented_at' => now(),
            'consent_ip' => $ip,
        ]);

        try {
            $session = $gateway->startCheckout(new CheckoutRequest(
                orderId: $order->id,
                amount: $amount,
                itemId: "offer-{$offer->id}",
                itemName: $offer->name,
                subMerchantKey: $account === 'own' ? null : (string) PayoutProfile::query()->value('provider_key'),
                subMerchantPrice: $account === 'own' ? null : $split->toTenant,
                buyer: $this->buyer($customer, $buyerName, $offer, $ip),
                callbackUrl: route('payment.return'),
            ));
        } catch (PaymentProviderError $e) {
            if ($appointment !== null) {
                $this->releaseHolds->release($appointment, OrderStatus::Failed, "provider:{$e->providerCode}");
            } else {
                $order->update(['status' => OrderStatus::Failed, 'failure_reason' => "provider:{$e->providerCode}"]);
            }

            throw $e;
        }

        $order->update(['provider_token' => $session->token]);

        return ['order' => $order, 'session' => $session];
    }

    /** Placeholders where we do not ask the customer (plan Global Constraints, "Alıcı alanları"). */
    private function buyer(Customer $customer, string $fullName, Offer $offer, string $ip): Buyer
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $surname = count($parts) > 1 ? array_pop($parts) : ($parts[0] ?? '-');
        $name = $parts !== [] ? implode(' ', $parts) : $surname;

        return new Buyer(
            id: (string) $customer->id,
            name: $name,
            surname: $surname,
            email: $customer->email ?: 'noreply@'.config('bukla.app_domain'),
            gsmNumber: $customer->phone,
            address: TenantProfile::query()->value('address') ?: $offer->tenant->name,
            ip: $ip,
        );
    }
}
