<?php

/*
 * E-arşiv invoices in the tenant's name (Faz 10) through the tenant's own Paraşüt account.
 * Drivers: fake (local, tests), parasut (production). Client credentials come from .env.
 */
return [
    'driver' => env('INVOICING_DRIVER', 'fake'),

    'parasut' => [
        'client_id' => env('PARASUT_CLIENT_ID'),
        'client_secret' => env('PARASUT_CLIENT_SECRET'),
        'auth_url' => 'https://id.parasut.com/realms/parasut/protocol/openid-connect/auth',
        'token_url' => 'https://id.parasut.com/realms/parasut/protocol/openid-connect/token',
        'api_url' => 'https://api.parasut.com/v4',
    ],

    // GİB's number for a final consumer whose TCKN is unknown (Bukla never asks for it).
    'final_consumer_tax_number' => '11111111111',

    'vat_rates' => [0, 1, 10, 20],

    // A running Paraşüt job is asked again after this many seconds, at most max_polls times.
    'poll_seconds' => 30,
    'max_polls' => 20,
];
