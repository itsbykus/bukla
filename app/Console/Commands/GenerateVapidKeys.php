<?php

namespace App\Console\Commands;

use App\Models\PushSubscription;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Writes a new VAPID key pair for Web Push into .env. The values are never printed. */
class GenerateVapidKeys extends Command
{
    protected $signature = 'bukla:vapid {--force : Replace existing keys (every browser has to turn notifications on again)}';

    protected $description = 'Web Push için VAPID anahtarlarını üretip .env dosyasına yazar';

    public function handle(): int
    {
        $path = app()->environmentFilePath();
        if (! is_file($path)) {
            $this->error(".env bulunamadı: {$path}");

            return self::FAILURE;
        }

        $env = (string) file_get_contents($path);
        $exists = preg_match('/^VAPID_PUBLIC_KEY=\S+/m', $env) === 1;
        if ($exists && ! $this->option('force')) {
            $this->error('VAPID anahtarları zaten var. Yenilersen tüm tarayıcı abonelikleri geçersiz olur; emin isen --force ekle.');

            return self::FAILURE;
        }

        $keys = VAPID::createVapidKeys();
        foreach (['VAPID_PUBLIC_KEY' => $keys['publicKey'], 'VAPID_PRIVATE_KEY' => $keys['privateKey']] as $name => $value) {
            $line = "{$name}={$value}"; // base64url: no characters preg_replace would read as references
            $env = preg_match("/^{$name}=.*$/m", $env) === 1
                ? preg_replace("/^{$name}=.*$/m", $line, $env)
                : rtrim($env, "\n")."\n{$line}\n";
        }
        file_put_contents($path, $env);

        if ($exists) {
            PushSubscription::query()->delete(); // bound to the old key; the push service would refuse them
        }

        $this->info('VAPID anahtarları .env dosyasına eklendi.');
        if (preg_match('/^VAPID_SUBJECT=\S+/m', $env) !== 1) {
            $this->line('VAPID_SUBJECT boş: sitenin https adresi kullanılır. İstersen bir mailto: adresi yaz.');
        }

        return self::SUCCESS;
    }
}
