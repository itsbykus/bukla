<?php

it('reads the product name and domains from config/bukla.php', function () {
    expect(config('bukla.name'))->toBe('Bukla')
        ->and(config('bukla.app_domain'))->toBe('bukla.app')
        ->and(config('bukla.site_domain'))->toBe('getbukla.com')
        ->and(config('bukla.locales'))->toBe(['tr', 'en']);
});

it('lets the environment override the domains', function () {
    $_ENV['BUKLA_APP_DOMAIN'] = $_SERVER['BUKLA_APP_DOMAIN'] = 'bukla.test';

    try {
        $config = require config_path('bukla.php');
    } finally {
        unset($_ENV['BUKLA_APP_DOMAIN'], $_SERVER['BUKLA_APP_DOMAIN']);
    }

    expect($config['app_domain'])->toBe('bukla.test');
});

it('names the app Bukla', function () {
    expect(config('app.name'))->toBe('Bukla');
});

it('words the branding feature with the brand name', function () {
    expect(__('features.remove_branding', ['brand' => 'bukla']))->toBe('"bukla ile oluşturuldu" yazısını kaldırma');
});

it('documents the brand settings in .env.example', function () {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toContain('APP_NAME=Bukla', 'BUKLA_APP_DOMAIN=', 'BUKLA_SITE_DOMAIN=');
});
