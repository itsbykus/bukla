<?php

namespace App\Console\Commands;

use App\Enums\BillingInterval;
use App\Enums\SubMerchantType;
use App\Payments\Data\Buyer;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\SubMerchant;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\Iyzico\IyzicoSubscriptions;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Checks the iyzico integration against the SANDBOX (plan Faz 3 Task 11). Never runs against
 * the live API. Step 1 opens a ₺1 marketplace checkout to pay by hand with a test card
 * (5528790000000008, any future date, any CVC, 3-D code 123456); step 2 (--token) reads the
 * result, approves the item and refunds ₺0,50; --subscriptions creates a product and a plan.
 */
class IyzicoSmoke extends Command
{
    protected $signature = 'bukla:iyzico-smoke {--token= : Token printed by the first run, after paying} {--subscriptions : Also try the subscription API}';

    protected $description = 'Try the iyzico sandbox: sub-merchant, ₺1 checkout, approval, refund, subscriptions';

    public function handle(): int
    {
        $config = config('payments.iyzico');
        if (blank($config['api_key']) || blank($config['secret_key'])) {
            $this->error('IYZICO_API_KEY and IYZICO_SECRET_KEY are not set.');

            return self::FAILURE;
        }
        if (! str_contains((string) $config['base_url'], 'sandbox')) {
            $this->error('IYZICO_BASE_URL is not the sandbox. This command only runs against the sandbox.');

            return self::FAILURE;
        }

        $gateway = IyzicoGateway::fromConfig();

        try {
            $this->option('token') ? $this->settle($gateway, (string) $this->option('token')) : $this->start($gateway);
            if ($this->option('subscriptions')) {
                $this->subscriptions();
            }
        } catch (PaymentProviderError $e) {
            $this->error("iyzico: {$e->providerCode} {$e->getMessage()}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function start(IyzicoGateway $gateway): void
    {
        $key = $gateway->registerSubMerchant(new SubMerchant(
            SubMerchantType::Personal, 'smoke-'.Str::lower(Str::random(10)), 'Deneme', 'Satıcı', 'deneme@example.com', '+905350000000',
            'Deneme Mah. 1, İstanbul', 'TR330006100519786457841326', '10000000146', null, null, null,
        ));
        $this->info("TAMAM sub-merchant: {$key}");

        $one = Money::of(100, 'TRY');
        $session = $gateway->startCheckout(new CheckoutRequest(
            orderId: 'smoke-'.Str::lower(Str::random(10)), amount: $one, itemId: 'offer-smoke', itemName: 'Deneme hizmeti',
            subMerchantKey: $key, subMerchantPrice: Money::of(92, 'TRY'),
            buyer: new Buyer('smoke', 'Deneme', 'Müşteri', 'deneme@example.com', '+905350000001', 'Deneme Mah. 1', '127.0.0.1'),
            callbackUrl: url('/odeme/donus'),
        ));
        $this->info("TAMAM checkout: {$session->pageUrl}");
        $this->line("Pay there with 5528790000000008, then run: php artisan bukla:iyzico-smoke --token={$session->token}");
    }

    private function settle(IyzicoGateway $gateway, string $token): void
    {
        $result = $gateway->fetchCheckout($token);
        $this->info('TAMAM result: '.json_encode([
            'paid' => $result->paid, 'basketId' => $result->basketId, 'paid_minor' => $result->paidAmount?->amount,
            'transactionId' => $result->transactionId, 'fee_minor' => $result->providerFee?->amount, 'fraud' => $result->fraudStatus,
        ]));
        if (! $result->paid || $result->transactionId === null) {
            return;
        }

        $gateway->approveItem($result->transactionId);
        $this->info('TAMAM approve');
        $this->info('TAMAM refund: '.$gateway->refundItem($result->transactionId, Money::of(50, 'TRY'), '127.0.0.1'));
    }

    private function subscriptions(): void
    {
        $subscriptions = IyzicoSubscriptions::fromConfig();
        $product = $subscriptions->createProduct('Bukla deneme '.Str::random(6));
        $this->info("TAMAM product: {$product}");
        $this->info('TAMAM plan: '.$subscriptions->createPricingPlan($product, 'Deneme aylık', Money::of(100, 'TRY'), BillingInterval::Monthly));
    }
}
