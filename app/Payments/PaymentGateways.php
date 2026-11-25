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
use App\Payments\Paytr\PaytrGateway;

/**
 * Which provider account a payment goes through (spec §10). New orders use the tenant's own (iyzico or
 * PayTR) account while it is connected and the plan allows it; an existing order always goes back to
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

    /** @return array{0: PaymentGateway, 1: string, 2: ?TenantPaymentAccount} the gateway, the order's provider_account and its own account */
    public function forTenant(Tenant $tenant): array
    {
        $account = $this->entitlements->can($tenant, Feature::OwnPaymentProvider) ? TenantPaymentAccount::active() : null;

        return $account ? [$this->own($account), 'own', $account] : [$this->platform, 'platform', null];
    }

    public function forOrder(Order $order): PaymentGateway
    {
        if ($order->provider_account !== 'own') {
            return $this->platform;
        }
        // Orders from before payment_account_id (Faz 10) had the tenant's only row.
        $account = $order->paymentAccount ?? TenantPaymentAccount::query()->oldest('id')->firstOrFail();

        return $this->own($account);
    }

    /** A gateway on someone's own keys (also used to check keys before they are saved, on an unsaved row). */
    public function own(TenantPaymentAccount $account): PaymentGateway
    {
        if (config('payments.driver') === 'fake') {
            return $this->fakes[$account->api_key] ??= new FakeGateway;
        }

        return match ($account->provider) {
            'paytr' => new PaytrGateway((string) $account->merchant_id, $account->api_key, $account->secret_key,
                rtrim((string) config('payments.paytr.base_url'), '/'), (bool) config('payments.paytr.test_mode')),
            default => new IyzicoGateway(new IyzicoClient($account->api_key, $account->secret_key, rtrim((string) config('payments.iyzico.base_url'), '/'))),
        };
    }
}
