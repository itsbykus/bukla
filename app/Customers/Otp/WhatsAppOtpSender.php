<?php

namespace App\Customers\Otp;

use App\WhatsApp\WhatsAppGateway;

/** The code from the platform's own number, as Meta's copy-code authentication template (spec §7 step 3). */
final class WhatsAppOtpSender implements OtpSender
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function send(string $phone, string $code): void
    {
        $this->gateway->sendTemplate(
            (string) config('whatsapp.platform.phone_number_id'),
            (string) config('whatsapp.platform.token'),
            $phone,
            (string) config('whatsapp.templates.otp.name'),
            (string) config('app.locale'),
            [$code],
            $code,
        );
    }
}
