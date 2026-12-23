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
        'payments.iyzico.webhook_signature_required' => true,
        'whatsapp.driver' => 'cloud',
        'bukla.otp.driver' => 'whatsapp',
        'services.google.driver' => 'google',
        // Credentials (final review I7) and the secure session cookie (I9).
        'session.secure' => true,
        'database.connections.pgsql.password' => 'db',
        'mail.mailers.smtp.host' => 'smtp.gmail.com',
        'mail.mailers.smtp.username' => 'destek@bukla.app',
        'mail.mailers.smtp.password' => 'app-password',
        'mail.from.address' => 'destek@bukla.app',
        'filesystems.disks.s3.key' => 'k',
        'filesystems.disks.s3.secret' => 's',
        'filesystems.disks.s3.region' => 'fsn1',
        'filesystems.disks.s3.endpoint' => 'https://fsn1.your-objectstorage.com',
        'payments.iyzico.api_key' => 'a',
        'payments.iyzico.secret_key' => 'b',
        'payments.iyzico.merchant_id' => 'c',
        'whatsapp.app_secret' => 'd',
        'whatsapp.webhook_verify_token' => 'e',
        'whatsapp.platform.phone_number_id' => 'f',
        'whatsapp.platform.token' => 'g',
        'services.google.client_id' => 'h',
        'services.google.client_secret' => 'i',
        'invoicing.driver' => 'parasut',
        'invoicing.parasut.client_id' => 'j',
        'invoicing.parasut.client_secret' => 'k',
        'assistant.driver' => 'claude',
        'services.anthropic.key' => 'sk-ant-test',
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
    'paytr test mode' => ['payments.paytr.test_mode', true],
    'fake whatsapp' => ['whatsapp.driver', 'fake'],
    'log otp' => ['bukla.otp.driver', 'log'],
    'fake google' => ['services.google.driver', 'fake'],
    'insecure session cookie' => ['session.secure', null],
    'no db password' => ['database.connections.pgsql.password', ''],
    'no smtp host' => ['mail.mailers.smtp.host', ''],
    'no smtp user' => ['mail.mailers.smtp.username', null],
    'no smtp password' => ['mail.mailers.smtp.password', null],
    'no from address' => ['mail.from.address', ''],
    'no s3 key' => ['filesystems.disks.s3.key', ''],
    'no s3 secret' => ['filesystems.disks.s3.secret', null],
    'no s3 region' => ['filesystems.disks.s3.region', ''],
    'no s3 endpoint' => ['filesystems.disks.s3.endpoint', null],
    'no iyzico api key' => ['payments.iyzico.api_key', ''],
    'no iyzico secret' => ['payments.iyzico.secret_key', null],
    'no iyzico merchant' => ['payments.iyzico.merchant_id', ''],
    'no whatsapp app secret' => ['whatsapp.app_secret', ''],
    'no webhook verify token' => ['whatsapp.webhook_verify_token', null],
    'no platform phone id' => ['whatsapp.platform.phone_number_id', ''],
    'no platform token' => ['whatsapp.platform.token', null],
    'no google client id' => ['services.google.client_id', ''],
    'no google client secret' => ['services.google.client_secret', null],
    'fake invoicing' => ['invoicing.driver', 'fake'],
    'no parasut client id' => ['invoicing.parasut.client_id', ''],
    'no parasut client secret' => ['invoicing.parasut.client_secret', null],
    'fake assistant' => ['assistant.driver', 'fake'],
    'no anthropic key' => ['services.anthropic.key', ''],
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
