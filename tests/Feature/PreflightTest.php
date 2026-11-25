<?php

use App\Console\Commands\Preflight;

beforeEach(function () {
    // Every production condition met (Faz 9 plan, Global Constraints).
    config([
        'app.debug' => false,
        'app.url' => 'https://bukla.app',
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'legal.draft' => false,
        'legal.company.name' => 'Bukla Teknoloji A.Ş.',
        'legal.company.address' => 'İstanbul',
        'legal.company.email' => 'kvkk@bukla.app',
        'mail.default' => 'smtp',
        'bukla.digital_disk' => 's3',
        'filesystems.disks.s3.bucket' => 'bukla-digital',
        'services.webpush.public_key' => 'pub',
        'services.webpush.private_key' => 'priv',
        'services.webpush.subject' => 'mailto:destek@bukla.app',
        'session.domain' => null,
        'bukla.tls_ask_ips' => ['127.0.0.1', '10.0.0.2'],
        'bukla.custom_domain_target' => 'domains.bukla.app',
        'queue.default' => 'database',
        'database.connections.pgsql.options' => [],
        'payments.driver' => 'iyzico',
        'payments.iyzico.base_url' => 'https://api.iyzipay.com',
        'whatsapp.driver' => 'cloud',
        'bukla.otp.driver' => 'whatsapp',
        'services.google.driver' => 'google',
    ]);
});

it('passes with a complete production config', function () {
    expect(Preflight::problems())->toBe([]);

    $this->artisan('bukla:preflight')->expectsOutputToContain('Preflight OK')->assertExitCode(0);
});

it('fails on each condition', function (string $key, mixed $value) {
    config([$key => $value]);

    expect(Preflight::problems())->toHaveCount(1);
    $this->artisan('bukla:preflight')->assertExitCode(1);
})->with([
    'debug on' => ['app.debug', true],
    'http url' => ['app.url', 'http://bukla.app'],
    'no app key' => ['app.key', ''],
    'legal draft' => ['legal.draft', true],
    'company placeholder' => ['legal.company.name', '[Şirket unvanı]'],
    'address placeholder' => ['legal.company.address', '[Şirket adresi]'],
    'email placeholder' => ['legal.company.email', '[KVKK başvuru e-postası]'],
    'mail to log' => ['mail.default', 'log'],
    'mail to array' => ['mail.default', 'array'],
    'local digital disk' => ['bukla.digital_disk', 'local'],
    'no bucket' => ['filesystems.disks.s3.bucket', null],
    'no vapid public' => ['services.webpush.public_key', ''],
    'no vapid private' => ['services.webpush.private_key', null],
    'no vapid subject' => ['services.webpush.subject', ''],
    'session domain' => ['session.domain', '.bukla.app'],
    'only local tls ask ips' => ['bukla.tls_ask_ips', ['127.0.0.1', '::1']],
    'no custom domain target' => ['bukla.custom_domain_target', ''],
    'sync queue' => ['queue.default', 'sync'],
    'persistent pdo' => ['database.connections.pgsql.options', [PDO::ATTR_PERSISTENT => true]],
    'fake payments' => ['payments.driver', 'fake'],
    'iyzico sandbox' => ['payments.iyzico.base_url', 'https://sandbox-api.iyzipay.com'],
    'fake whatsapp' => ['whatsapp.driver', 'fake'],
    'log otp' => ['bukla.otp.driver', 'log'],
    'fake google' => ['services.google.driver', 'fake'],
]);

it('lists every problem at once', function () {
    config(['app.debug' => true, 'legal.draft' => true, 'mail.default' => 'log']);

    expect(Preflight::problems())->toHaveCount(3);
    $this->artisan('bukla:preflight')
        ->expectsOutputToContain('APP_DEBUG')
        ->expectsOutputToContain('LEGAL_DRAFT')
        ->expectsOutputToContain('MAIL_MAILER')
        ->assertExitCode(1);
});
