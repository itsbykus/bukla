<?php

/*
 * Payments (Faz 3). Values the plan pins live here and nowhere else.
 * Secrets come from .env (names in .env.example).
 */
return [
    // fake | iyzico. fake = in-memory provider for tests and local work without keys.
    'driver' => env('PAYMENT_DRIVER', 'fake'),

    'iyzico' => [
        'api_key' => env('IYZICO_API_KEY'),
        'secret_key' => env('IYZICO_SECRET_KEY'),
        'merchant_id' => env('IYZICO_MERCHANT_ID'),
        'base_url' => env('IYZICO_BASE_URL', 'https://sandbox-api.iyzipay.com'),
        'webhook_signature_required' => (bool) env('IYZICO_WEBHOOK_SIGNATURE_REQUIRED', false),
    ],

    // How long a paid slot is held while the customer pays (spec §8: about 10 minutes).
    // A Profesyonel tenant's own PayTR store (Faz 10); keys live on the tenant's account row, not here.
    'paytr' => [
        'base_url' => 'https://www.paytr.com',
        'test_mode' => (bool) env('PAYTR_TEST_MODE', false),
    ],

    'hold_minutes' => 10,

    // The tenant's share is approved for transfer this long after the appointment ends.
    'approve_after_hours' => 24,

    // Pending orders are re-checked with the provider within this window, then expire.
    'reconcile_window_minutes' => 60,

    // A payment link the esnaf sends (or a membership renewal link) stays valid this long.
    'link_ttl_days' => 7,

    // Smallest amount we charge (₺1).
    'min_charge_minor' => 100,

    'subscription' => [
        'grace_days' => 7,
        'retry_every_hours' => 24,
    ],
];
