<?php

use Illuminate\Support\Facades\Http;

it('refuses to run against the live iyzico API', function () {
    Http::fake();
    config(['payments.iyzico.base_url' => 'https://api.iyzipay.com', 'payments.iyzico.api_key' => 'k', 'payments.iyzico.secret_key' => 's']);

    $this->artisan('bukla:iyzico-smoke')->expectsOutputToContain('sandbox')->assertFailed();
    Http::assertNothingSent();
});

it('refuses to run without keys', function () {
    Http::fake();
    config(['payments.iyzico.api_key' => null, 'payments.iyzico.secret_key' => null]);

    $this->artisan('bukla:iyzico-smoke')->expectsOutputToContain('IYZICO_API_KEY')->assertFailed();
    Http::assertNothingSent();
});

it('registers a test sub-merchant and opens a ₺1 checkout in the sandbox', function () {
    config(['payments.iyzico.base_url' => 'https://sandbox-api.iyzipay.com', 'payments.iyzico.api_key' => 'k', 'payments.iyzico.secret_key' => 's']);
    Http::fake([
        'sandbox-api.iyzipay.com/onboarding/submerchant' => Http::response(['status' => 'success', 'subMerchantKey' => 'smk']),
        'sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/auth/ecom' => Http::response([
            'status' => 'success', 'token' => 'tok', 'checkoutFormContent' => base64_encode('<script></script>'), 'paymentPageUrl' => 'https://sandbox/pay/tok',
        ]),
    ]);

    $this->artisan('bukla:iyzico-smoke')
        ->expectsOutputToContain('https://sandbox/pay/tok')
        ->expectsOutputToContain('--token=tok')
        ->assertSuccessful();
});
