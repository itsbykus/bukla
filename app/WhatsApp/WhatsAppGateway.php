<?php

namespace App\WhatsApp;

/** The only WhatsApp surface the app sees (Faz 5). Meta Cloud API is the first driver. */
interface WhatsAppGateway
{
    /**
     * @param  list<string>  $bodyParams
     * @return string the provider's message id
     */
    public function sendTemplate(string $phoneNumberId, string $token, string $to, string $template, string $locale, array $bodyParams, ?string $otpButtonParam = null): string;

    /** Embedded Signup: the code from the browser → the business's access token. */
    public function exchangeCode(string $code): string;

    /** @return list<array{id: string, display_phone_number: string}> */
    public function phoneNumbers(string $wabaId, string $token): array;

    public function subscribeApp(string $wabaId, string $token): void;

    public function registerPhone(string $phoneNumberId, string $token, string $pin): void;

    /** @return string Meta's status, e.g. PENDING | APPROVED | REJECTED */
    public function createTemplate(string $wabaId, string $token, string $name, string $category, string $locale, string $body, int $paramCount): string;

    /** A free-text reply inside the 24-hour window the customer opened by writing (no template). Returns the message id. */
    public function sendText(string $phoneNumberId, string $token, string $to, string $body): string;
}
