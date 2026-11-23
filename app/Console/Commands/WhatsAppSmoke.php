<?php

namespace App\Console\Commands;

use App\Messaging\MessageKind;
use App\WhatsApp\CloudApiGateway;
use App\WhatsApp\WhatsAppError;
use Illuminate\Console\Command;

/**
 * Checks the Meta Cloud API with the platform's test number (plan Faz 5 Task 8): sends one
 * confirmation and one OTP template to {to}, then lists what still has to be checked by hand.
 * Run bukla:whatsapp-platform-templates first and wait for Meta's approval.
 */
final class WhatsAppSmoke extends Command
{
    protected $signature = 'bukla:whatsapp-smoke {to : Recipient in E.164, e.g. +905321234567}';

    protected $description = 'Try the Meta Cloud API: one confirmation and one OTP template from the platform number';

    private const TO_CHECK = [
        'Embedded Signup coexistence: does FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING carry phone_number_id?',
        'Graph version in WHATSAPP_GRAPH_VERSION is current',
        'Meta accepts a URL as a body parameter of a UTILITY template',
        'Error code for "template already exists"',
        'Error codes that mean the number is gone (190, 200, 10, 131031, 133010)',
        'account_update event names (PARTNER_REMOVED, ACCOUNT_DELETED, DISABLED_UPDATE)',
    ];

    public function handle(): int
    {
        $platform = config('whatsapp.platform');
        if (blank($platform['phone_number_id']) || blank($platform['token'])) {
            $this->error('WHATSAPP_PLATFORM_PHONE_NUMBER_ID and WHATSAPP_PLATFORM_TOKEN are not set.');

            return self::FAILURE;
        }

        $gateway = CloudApiGateway::fromConfig();
        $to = (string) $this->argument('to');
        try {
            $id = $gateway->sendTemplate($platform['phone_number_id'], $platform['token'], $to, MessageKind::Confirmation->template(), config('app.locale'),
                __('whatsapp.samples.confirmation'));
            $this->info("Confirmation sent: {$id}");
            $id = $gateway->sendTemplate($platform['phone_number_id'], $platform['token'], $to, config('whatsapp.templates.otp.name'), config('app.locale'), ['123456'], '123456');
            $this->info("OTP sent: {$id}");
        } catch (WhatsAppError $e) {
            $this->error("Meta error {$e->metaCode}: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->line('Still to check by hand:');
        foreach (self::TO_CHECK as $item) {
            $this->line("  - {$item}");
        }

        return self::SUCCESS;
    }
}
