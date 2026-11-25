<?php

namespace App\Console\Commands;

use App\WhatsApp\SyncTemplates;
use Illuminate\Console\Command;

/** Creates the message templates (and the OTP one) on the platform's own WhatsApp account. */
final class WhatsAppPlatformTemplates extends Command
{
    protected $signature = 'bukla:whatsapp-platform-templates';

    protected $description = "Create Bukla's WhatsApp templates on the platform number's account";

    public function handle(SyncTemplates $sync): int
    {
        $statuses = $sync->forPlatform();
        $this->table(['Template', 'Language', 'Status'], collect($statuses)->map(fn ($status, $key) => [...explode(':', $key, 2), $status])->values()->all());

        return $statuses === [] ? self::FAILURE : self::SUCCESS;
    }
}
