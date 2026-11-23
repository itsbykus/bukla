<?php

namespace App\Payments;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Payments\Fake\FakeGateway;
use App\Payments\Iyzico\IyzicoClient;
use App\Payments\Iyzico\IyzicoGateway;

/**
 * Which provider account a payment goes through (spec §10). New orders use the tenant's own iyzico
 * account while it is connected and the plan allows it; an existing order always goes back to
 * the account it was opened with (paying, checking, refunding), whatever the plan is now.
 * Call inside the tenant's context.
 */
final class PaymentGateways
{
    /** @var array<string, FakeGateway> one fake per own account (tests, local) */
    private array $fakes = [];

    public function __construct(
        private readonly PaymentGateway $platform,
        private readonly Entitlements $entitlements,
    ) {}

    /** @return array{0: PaymentGateway, 1: string} the gateway and the order's provider_account */
    public function forTenant(Tenant $tenant): array
    {
        $account = $this->entitlements->can($tenant, Feature::OwnPaymentProvider) ? TenantPaymentAccount::active() : null;

        return $account ? [$this->own($account->api_key, $account->secret_key), 'own'] : [$this->platform, 'platform'];
    }

    public function forOrder(Order $order): PaymentGateway
    {
        if ($order->provider_account !== 'own') {
            return $this->platform;
        }
        $account = TenantPaymentAccount::query()->firstOrFail();

        return $this->own($account->api_key, $account->secret_key);
    }

    /** A gateway on someone's own keys (also used to check keys before they are saved). */
    public function own(string $apiKey, string $secretKey): PaymentGateway
    {
        if (config('payments.driver') === 'fake') {
            return $this->fakes[$apiKey] ??= new FakeGateway;
        }

        return new IyzicoGateway(new IyzicoClient($apiKey, $secretKey, rtrim((string) config('payments.iyzico.base_url'), '/')));
    }
}
