<?php

namespace App\WhatsApp;

use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;

/**
 * Creates our message templates on a WhatsApp account and stores Meta's answer per template.
 * Messages go out from the tenant's own WABA, so every tenant needs its own copies (spec §9).
 * Texts come from lang/{locale}/whatsapp.php, one set per language.
 */
final class SyncTemplates
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function forTenant(Tenant $tenant): void
    {
        app(CurrentTenant::class)->run($tenant, function () use ($tenant) {
            $connection = WhatsAppConnection::query()->first();
            if (! $connection?->isConnected()) {
                return;
            }

            $created = $this->create($connection->waba_id, (string) $connection->access_token, $tenant->locale, withOtp: false);
            $statuses = collect($created)->mapWithKeys(fn (string $status, string $name) => [WhatsAppConnection::templateKey($name, $tenant->locale) => $status])->all();
            $connection->update(['templates' => $statuses + ($connection->templates ?? [])]);
        });
    }

    /**
     * The platform's own account sends for every tenant, so it holds the templates (plus the OTP one) in every language.
     *
     * @return array<string, string> "name:locale" => status
     */
    public function forPlatform(): array
    {
        $statuses = [];
        foreach (config('bukla.locales') as $locale) {
            foreach ($this->create((string) config('whatsapp.platform.waba_id'), (string) config('whatsapp.platform.token'), $locale, withOtp: true) as $name => $status) {
                $statuses["{$name}:{$locale}"] = $status;
            }
        }

        return $statuses;
    }

    /** @return array<string, string> template name => status (templates that failed are left out) */
    private function create(string $wabaId, string $token, string $locale, bool $withOtp): array
    {
        $statuses = [];
        foreach (config('whatsapp.templates') as $kind => $template) {
            if ($kind === 'otp' && ! $withOtp) {
                continue;
            }
            try {
                $statuses[$template['name']] = $this->gateway->createTemplate(
                    $wabaId, $token, $template['name'], $template['category'], $locale,
                    __("whatsapp.templates.{$kind}", [], $locale), $template['params'],
                );
            } catch (WhatsAppError $e) {
                report($e); // e.g. already exists: keep the status we knew; Meta's webhook updates it
            }
        }

        return $statuses;
    }
}
