<?php

/*
 * Product identity. Never hard-code the name or domains elsewhere; read them from here.
 * Brand kit: docs/brand/.
 */
return [
    'name' => env('BUKLA_NAME', 'Bukla'),

    // Where tenant pages live: {app_domain}/{slug} and {slug}.{app_domain}.
    'app_domain' => env('BUKLA_APP_DOMAIN', 'bukla.app'),

    // Marketing site.
    'site_domain' => env('BUKLA_SITE_DOMAIN', 'getbukla.com'),

    // UI languages users and tenants may choose. First one is the default.
    'locales' => ['tr', 'en'],
];
