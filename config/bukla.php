<?php

/*
 * Product identity. Never hard-code the name or domains elsewhere; read them from here.
 * Brand kit: docs/brand/.
 */
return [
    'name' => env('BUKLA_NAME', 'Bukla'),

    // Where tenant pages live: {slug}.{app_domain} (the old {app_domain}/{slug} form redirects there).
    'app_domain' => env('BUKLA_APP_DOMAIN', 'bukla.app'),

    // Own domains (Faz 7): esnaf points a CNAME here; only these IPs may ask whether a certificate may be issued.
    'custom_domain_target' => env('BUKLA_CUSTOM_DOMAIN_TARGET') ?: 'sites.bukla.app',
    // An empty value (as in .env.example) means unset: only this host may ask.
    'tls_ask_ips' => array_values(array_filter(explode(',', (string) (env('BUKLA_TLS_ASK_IPS') ?: '127.0.0.1,::1')))),

    // Marketing site.
    'site_domain' => env('BUKLA_SITE_DOMAIN', 'getbukla.com'),

    // UI languages users and tenants may choose. First one is the default.
    'locales' => ['tr', 'en'],

    // Customer phone verification (Faz 4). Drivers: log (local), array (tests), whatsapp (production, Faz 5).
    'otp' => [
        'driver' => env('OTP_DRIVER', 'log'),
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'sends_per_phone' => ['max' => 3, 'decay_seconds' => 600],
        'sends_per_ip' => ['max' => 10, 'decay_seconds' => 3600],
        // Wrong codes per phone, across all codes sent: blocks sending and verifying for an hour.
        // Short on purpose: someone who knows a customer's number can trip it (lockout vs guessing).
        'failures_per_phone' => ['max' => 10, 'decay_seconds' => 3600],
        'failures_per_phone_daily' => ['max' => 30, 'decay_seconds' => 86400],
        // How long a verified phone is remembered on the same device (spec §18, Builder).
        'remember_days' => 30,
    ],

    // Digital files sold by tenants (Faz 4). Never the public disk; S3 in Faz 9.
    'digital_disk' => env('DIGITAL_DISK', 'local'),
    'download_link_hours' => 72,
    'digital_max_kb' => 51200,
    'digital_mime_types' => [
        'application/pdf', 'application/epub+zip', 'application/zip', 'audio/mpeg', 'audio/mp4', 'image/png', 'image/jpeg',
    ],
];
