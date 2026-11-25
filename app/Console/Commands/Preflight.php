<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;

/**
 * Production launch check (Faz 9): the container's entrypoint runs this before migrations when APP_ENV=production
 * and refuses to start on any problem. Messages name the variable, never its value.
 */
class Preflight extends Command
{
    protected $signature = 'bukla:preflight';

    protected $description = 'List every setting that is not ready for production (exit 1 if any)';

    public function handle(): int
    {
        $problems = self::problems();

        if ($problems === []) {
            $this->info('Preflight OK');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return self::FAILURE;
    }

    /** @return list<string> */
    public static function problems(): array
    {
        $filled = fn (string $key) => filled(config($key));
        $real = fn (string $key) => $filled($key) && ! str_starts_with((string) config($key), '[');
        $proxyIps = array_diff((array) config('bukla.tls_ask_ips'), ['127.0.0.1', '::1']);

        $checks = [
            [config('app.debug') === false, 'APP_DEBUG must be false'],
            [str_starts_with((string) config('app.url'), 'https://'), 'APP_URL must start with https://'],
            [$filled('app.key'), 'APP_KEY must be set'],
            [config('legal.draft') === false, 'LEGAL_DRAFT must be false (lawyer approval)'],
            [$real('legal.company.name'), 'LEGAL_COMPANY_NAME must be set'],
            [$real('legal.company.address'), 'LEGAL_COMPANY_ADDRESS must be set'],
            [$real('legal.company.email'), 'LEGAL_COMPANY_EMAIL must be set'],
            [! in_array(config('mail.default'), ['log', 'array'], true), 'MAIL_MAILER must send real mail (not log/array)'],
            [config('bukla.digital_disk') === 's3', 'DIGITAL_DISK must be s3'],
            [$filled('filesystems.disks.s3.bucket'), 'AWS_BUCKET must be set'],
            [$filled('services.webpush.public_key'), 'VAPID_PUBLIC_KEY must be set (php artisan bukla:vapid)'],
            [$filled('services.webpush.private_key'), 'VAPID_PRIVATE_KEY must be set (php artisan bukla:vapid)'],
            [$filled('services.webpush.subject'), 'VAPID_SUBJECT must be set'],
            [blank(config('session.domain')), 'SESSION_DOMAIN must be empty (custom domains)'],
            [$proxyIps !== [], 'BUKLA_TLS_ASK_IPS must list the proxy address'],
            [$filled('bukla.custom_domain_target'), 'BUKLA_CUSTOM_DOMAIN_TARGET must be set'],
            [config('queue.default') === 'database', 'QUEUE_CONNECTION must be database'],
            // Tenant and RLS bypass settings live on the connection; a persistent one would leak them (Faz 1 M1).
            [empty(config('database.connections.pgsql.options')[PDO::ATTR_PERSISTENT] ?? false), 'DB connection must not be persistent'],
            [config('payments.driver') === 'iyzico', 'PAYMENT_DRIVER must be iyzico'],
            [config('payments.iyzico.base_url') === 'https://api.iyzipay.com', 'IYZICO_BASE_URL must be the live API'],
            [config('whatsapp.driver') === 'cloud', 'WHATSAPP_DRIVER must be cloud'],
            [config('bukla.otp.driver') === 'whatsapp', 'OTP_DRIVER must be whatsapp'],
            [config('services.google.driver') === 'google', 'GOOGLE_DRIVER must be google'],
        ];

        return array_values(array_map(fn ($check) => $check[1], array_filter($checks, fn ($check) => ! $check[0])));
    }
}
