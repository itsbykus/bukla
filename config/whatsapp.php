<?php

/*
 * WhatsApp (Faz 5). Meta Cloud API values come from the environment; template texts live in
 * lang/{locale}/whatsapp.php under the same keys (also used for the e-mail fallback).
 */
return [
    'driver' => env('WHATSAPP_DRIVER', 'fake'),
    'graph_version' => env('WHATSAPP_GRAPH_VERSION') ?: 'v23.0', // '' (unset in Docker Compose) means the default
    'app_id' => env('WHATSAPP_APP_ID'),
    'app_secret' => env('WHATSAPP_APP_SECRET'),
    'config_id' => env('WHATSAPP_CONFIG_ID'),
    'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),

    // The platform's own number: OTP codes, and notifications for tenants without a number (Standart/Pro).
    'platform' => [
        'waba_id' => env('WHATSAPP_PLATFORM_WABA_ID'),
        'phone_number_id' => env('WHATSAPP_PLATFORM_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_PLATFORM_TOKEN'),
    ],

    'templates' => [
        'confirmation' => ['name' => 'bukla_randevu_onay', 'category' => 'UTILITY', 'params' => 5],
        'reminder' => ['name' => 'bukla_randevu_hatirlatma', 'category' => 'UTILITY', 'params' => 5],
        'rescheduled' => ['name' => 'bukla_randevu_erteleme', 'category' => 'UTILITY', 'params' => 5],
        'cancelled' => ['name' => 'bukla_randevu_iptal', 'category' => 'UTILITY', 'params' => 4],
        'digital' => ['name' => 'bukla_dosya_teslim', 'category' => 'UTILITY', 'params' => 4],
        'payment_link' => ['name' => 'bukla_odeme_linki', 'category' => 'UTILITY', 'params' => 4],
        'membership_renewal' => ['name' => 'bukla_uyelik_yenileme', 'category' => 'UTILITY', 'params' => 4],
        'package_balance' => ['name' => 'bukla_paket_bakiyesi', 'category' => 'UTILITY', 'params' => 4],
        'otp' => ['name' => 'bukla_dogrulama_kodu', 'category' => 'AUTHENTICATION', 'params' => 1],
    ],
];
