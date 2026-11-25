<?php

namespace App\WhatsApp;

/** Tests and local development without a Meta app (WHATSAPP_DRIVER=fake). Refused in production. */
final class FakeWhatsApp implements WhatsAppGateway
{
    /** @var list<array{0: string, 1: array}> */
    public array $calls = [];

    /** @var array<string, int> method => Meta error code to throw once */
    private array $failures = [];

    /** @var array<string, list<string>> waba id => phone number ids */
    private array $owned = [];

    private int $sent = 0;

    public function failNext(string $method, int $code): void
    {
        $this->failures[$method] = $code;
    }

    /** @param list<string> $phoneNumberIds */
    public function owns(string $wabaId, array $phoneNumberIds): void
    {
        $this->owned[$wabaId] = $phoneNumberIds;
    }

    /** @return list<array> the arguments of every call to $method */
    public function callsTo(string $method): array
    {
        return array_values(array_map(fn ($c) => $c[1], array_filter($this->calls, fn ($c) => $c[0] === $method)));
    }

    public function sendTemplate(string $phoneNumberId, string $token, string $to, string $template, string $locale, array $bodyParams, ?string $otpButtonParam = null): string
    {
        $this->record(__FUNCTION__, compact('phoneNumberId', 'token', 'to', 'template', 'locale', 'bodyParams', 'otpButtonParam'));

        return 'wamid.fake-'.(++$this->sent);
    }

    public function sendText(string $phoneNumberId, string $token, string $to, string $body): string
    {
        $this->record(__FUNCTION__, compact('phoneNumberId', 'token', 'to', 'body'));

        return 'wamid.fake-'.(++$this->sent);
    }

    public function exchangeCode(string $code): string
    {
        $this->record(__FUNCTION__, compact('code'));

        return "token-for-{$code}";
    }

    public function phoneNumbers(string $wabaId, string $token): array
    {
        $this->record(__FUNCTION__, compact('wabaId', 'token'));

        // A WABA nobody configured has one number, so the panel's local "test connection" works.
        return array_map(fn ($id) => ['id' => $id, 'display_phone_number' => '+90 532 000 00 00'], $this->owned[$wabaId] ?? ["1{$wabaId}"]);
    }

    public function subscribeApp(string $wabaId, string $token): void
    {
        $this->record(__FUNCTION__, compact('wabaId', 'token'));
    }

    public function registerPhone(string $phoneNumberId, string $token, string $pin): void
    {
        $this->record(__FUNCTION__, compact('phoneNumberId', 'token', 'pin'));
    }

    public function createTemplate(string $wabaId, string $token, string $name, string $category, string $locale, string $body, int $paramCount): string
    {
        $this->record(__FUNCTION__, compact('wabaId', 'token', 'name', 'category', 'locale', 'body', 'paramCount'));

        return 'APPROVED';
    }

    private function record(string $method, array $args): void
    {
        if (isset($this->failures[$method])) {
            $code = $this->failures[$method];
            unset($this->failures[$method]);

            throw new WhatsAppError("fake {$method} failed", $code);
        }
        $this->calls[] = [$method, $args];
    }
}
