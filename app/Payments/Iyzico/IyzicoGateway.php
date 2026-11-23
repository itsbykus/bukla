<?php

namespace App\Payments\Iyzico;

use App\Enums\SubMerchantType;
use App\Payments\Data\CheckoutRequest;
use App\Payments\Data\CheckoutResult;
use App\Payments\Data\CheckoutSession;
use App\Payments\Data\SubMerchant;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * iyzico marketplace driver. Endpoints and fields: docs.iyzico.com (verified 2026-11-22,
 * table in docs/superpowers/plans/2026-11-22-faz-03-odeme.md Task 3).
 */
final class IyzicoGateway implements PaymentGateway
{
    /** iyzico asks for a TCKN and a city for every buyer; we do not ask the customer (plan Global Constraints). */
    private const BUYER_IDENTITY = '11111111111';

    private const BUYER_CITY = 'Istanbul';

    private const BUYER_COUNTRY = 'Turkey';

    public function __construct(private readonly IyzicoClient $client) {}

    public static function fromConfig(): self
    {
        return new self(IyzicoClient::fromConfig());
    }

    public function registerSubMerchant(SubMerchant $merchant): string
    {
        $response = $this->client->post('/onboarding/submerchant', [
            'subMerchantType' => $merchant->type->iyzico(),
            'subMerchantExternalId' => $merchant->externalId,
            ...$this->merchantFields($merchant),
        ]);

        return (string) $response['subMerchantKey'];
    }

    public function updateSubMerchant(SubMerchant $merchant, string $key): void
    {
        // The type cannot change after creation; iyzico refuses it on update.
        $this->client->put('/onboarding/submerchant', ['subMerchantKey' => $key, ...$this->merchantFields($merchant)]);
    }

    /** A cheap signed call: wrong keys are refused (used before saving a tenant's own account). */
    public function verifyCredentials(): bool
    {
        try {
            $this->client->post('/payment/bin/check', ['locale' => 'tr', 'binNumber' => '55287900']);

            return true;
        } catch (PaymentProviderError) {
            return false;
        }
    }

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        $price = IyzicoAmount::fromMinor($request->amount->amount);
        $buyer = $request->buyer;
        $address = [
            'contactName' => "{$buyer->name} {$buyer->surname}",
            'city' => self::BUYER_CITY,
            'country' => self::BUYER_COUNTRY,
            'address' => $buyer->address,
        ];

        $response = $this->client->post('/payment/iyzipos/checkoutform/initialize/auth/ecom', [
            'locale' => 'tr',
            'conversationId' => $request->orderId,
            'price' => $price,
            'paidPrice' => $price,
            'currency' => $request->amount->currency,
            'basketId' => $request->orderId,
            'paymentGroup' => 'PRODUCT',
            'callbackUrl' => $request->callbackUrl,
            'enabledInstallments' => [1],
            'buyer' => [
                'id' => $buyer->id,
                'name' => $buyer->name,
                'surname' => $buyer->surname,
                'gsmNumber' => $buyer->gsmNumber,
                'email' => $buyer->email,
                'identityNumber' => self::BUYER_IDENTITY,
                'registrationAddress' => $buyer->address,
                'ip' => $buyer->ip,
                'city' => self::BUYER_CITY,
                'country' => self::BUYER_COUNTRY,
            ],
            'shippingAddress' => $address,
            'billingAddress' => $address,
            'basketItems' => [[
                'id' => $request->itemId,
                'name' => Str::limit($request->itemName, 250, ''),
                'category1' => 'Hizmet',
                'itemType' => 'VIRTUAL',
                'price' => $price,
            ] + ($request->subMerchantKey === null ? [] : [
                // Marketplace only; the tenant's own merchant account takes no split.
                'subMerchantKey' => $request->subMerchantKey,
                'subMerchantPrice' => IyzicoAmount::fromMinor($request->subMerchantPrice->amount),
            ])],
        ]);

        return new CheckoutSession(
            (string) $response['token'],
            base64_decode((string) ($response['checkoutFormContent'] ?? ''), true) ?: (string) ($response['checkoutFormContent'] ?? ''),
            $response['paymentPageUrl'] ?? null,
        );
    }

    public function fetchCheckout(string $token): CheckoutResult
    {
        try {
            $r = $this->client->post('/payment/iyzipos/checkoutform/auth/ecom/detail', [
                'locale' => 'tr',
                'conversationId' => $token,
                'token' => $token,
            ]);
        } catch (PaymentProviderError $e) {
            // A declined card can come back as status=failure with the payment fields: that is
            // a result (not paid), not an outage. Anything else is a real error.
            if (! isset($e->payload['paymentStatus']) && ! isset($e->payload['basketId'])) {
                throw $e;
            }
            $r = ['paymentStatus' => 'FAILURE'] + $e->payload;
        }

        $fraud = (int) ($r['fraudStatus'] ?? 0);
        $succeeded = ($r['paymentStatus'] ?? null) === 'SUCCESS';
        $currency = (string) ($r['currency'] ?? 'TRY');
        $fee = isset($r['iyziCommissionFee']) || isset($r['iyziCommissionRateAmount'])
            ? Money::of(IyzicoAmount::toMinor($r['iyziCommissionFee'] ?? 0) + IyzicoAmount::toMinor($r['iyziCommissionRateAmount'] ?? 0), $currency)
            : null;

        return new CheckoutResult(
            paid: $succeeded && $fraud === 1,
            basketId: (string) ($r['basketId'] ?? ''),
            paidAmount: $succeeded && isset($r['paidPrice']) ? Money::of(IyzicoAmount::toMinor($r['paidPrice']), $currency) : null,
            paymentId: isset($r['paymentId']) ? (string) $r['paymentId'] : null,
            transactionId: isset($r['itemTransactions'][0]['paymentTransactionId']) ? (string) $r['itemTransactions'][0]['paymentTransactionId'] : null,
            providerFee: $fee,
            fraudStatus: $succeeded ? $fraud : -1,
            failureReason: $succeeded ? null : (string) ($r['errorMessage'] ?? $r['paymentStatus'] ?? 'FAILURE'),
        );
    }

    public function approveItem(string $transactionId): void
    {
        $this->client->post('/payment/iyzipos/item/approve', [
            'locale' => 'tr',
            'conversationId' => $transactionId,
            'paymentTransactionId' => $transactionId,
        ]);
    }

    public function refundItem(string $transactionId, Money $amount, string $ip): string
    {
        $response = $this->client->post('/payment/refund', [
            'locale' => 'tr',
            'conversationId' => $transactionId,
            'paymentTransactionId' => $transactionId,
            'price' => IyzicoAmount::fromMinor($amount->amount),
            'currency' => $amount->currency,
            'ip' => $ip,
        ]);

        return (string) ($response['paymentId'] ?? $response['paymentTransactionId'] ?? '');
    }

    /** Fields shared by create and update; company fields only for company types. */
    private function merchantFields(SubMerchant $m): array
    {
        $fields = [
            'locale' => 'tr',
            'conversationId' => $m->externalId,
            'name' => $m->legalCompanyTitle ?? "{$m->contactName} {$m->contactSurname}",
            'email' => $m->email,
            'gsmNumber' => $m->gsmNumber,
            'address' => $m->address,
            'iban' => $m->iban,
            'identityNumber' => $m->identityNumber,
            'currency' => 'TRY',
            'contactName' => $m->contactName,
            'contactSurname' => $m->contactSurname,
        ];

        if ($m->type !== SubMerchantType::Personal) {
            $fields += [
                'taxOffice' => $m->taxOffice,
                'legalCompanyTitle' => $m->legalCompanyTitle,
                'taxNumber' => $m->taxNumber,
            ];
        }

        return array_filter($fields, fn ($v) => $v !== null);
    }
}
