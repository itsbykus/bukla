<?php

namespace App\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta WhatsApp Cloud API over Laravel's HTTP client (Faz 5). Paths and bodies follow the
 * Graph API docs (checked 2026-11-23); "Doğrulanacak" items are tried with bukla:whatsapp-smoke.
 */
final class CloudApiGateway implements WhatsAppGateway
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $appId,
        private readonly string $appSecret,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            'https://graph.facebook.com/'.config('whatsapp.graph_version'),
            (string) config('whatsapp.app_id'),
            (string) config('whatsapp.app_secret'),
        );
    }

    public function sendTemplate(string $phoneNumberId, string $token, string $to, string $template, string $locale, array $bodyParams, ?string $otpButtonParam = null): string
    {
        $components = [['type' => 'body', 'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], array_values($bodyParams))]];
        if ($otpButtonParam !== null) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $otpButtonParam]]];
        }

        $json = $this->call(fn () => $this->client($token)->post("/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'to' => ltrim($to, '+'),
            'type' => 'template',
            'template' => ['name' => $template, 'language' => ['code' => $locale], 'components' => $components],
        ]));

        return (string) ($json['messages'][0]['id'] ?? '');
    }

    public function sendText(string $phoneNumberId, string $token, string $to, string $body): string
    {
        $json = $this->call(fn () => $this->client($token)->post("/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'to' => ltrim($to, '+'),
            'type' => 'text',
            'text' => ['body' => $body, 'preview_url' => true],
        ]));

        return (string) ($json['messages'][0]['id'] ?? '');
    }

    public function exchangeCode(string $code): string
    {
        $json = $this->call(fn () => Http::baseUrl($this->baseUrl)->acceptJson()->get('/oauth/access_token', [
            'client_id' => $this->appId, 'client_secret' => $this->appSecret, 'code' => $code,
        ]));

        return (string) ($json['access_token'] ?? throw new WhatsAppError('No access token in the response.'));
    }

    public function phoneNumbers(string $wabaId, string $token): array
    {
        $json = $this->call(fn () => $this->client($token)->get("/{$wabaId}/phone_numbers", ['fields' => 'id,display_phone_number']));

        return array_map(fn (array $n) => ['id' => (string) $n['id'], 'display_phone_number' => (string) ($n['display_phone_number'] ?? '')], $json['data'] ?? []);
    }

    public function subscribeApp(string $wabaId, string $token): void
    {
        $this->call(fn () => $this->client($token)->post("/{$wabaId}/subscribed_apps"));
    }

    public function registerPhone(string $phoneNumberId, string $token, string $pin): void
    {
        $this->call(fn () => $this->client($token)->post("/{$phoneNumberId}/register", ['messaging_product' => 'whatsapp', 'pin' => $pin]));
    }

    public function createTemplate(string $wabaId, string $token, string $name, string $category, string $locale, string $body, int $paramCount): string
    {
        $components = $category === 'AUTHENTICATION'
            ? [['type' => 'BODY', 'add_security_recommendation' => true], ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]]]
            // Meta asks for an example value per variable before it reviews the template.
            : [['type' => 'BODY', 'text' => $body, 'example' => ['body_text' => [array_map(fn (int $i) => "ornek{$i}", range(1, max(1, $paramCount)))]]]];

        $json = $this->call(fn () => $this->client($token)->post("/{$wabaId}/message_templates", [
            'name' => $name, 'language' => $locale, 'category' => $category, 'components' => $components,
        ]));

        return (string) ($json['status'] ?? 'PENDING');
    }

    private function client(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)->withToken($token)->acceptJson()->asJson();
    }

    /** @param callable(): Response $request */
    private function call(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            // Never the transport text: it can hold the request URL with the app secret.
            throw new WhatsAppError('Meta connection failed');
        }

        $json = (array) $response->json();
        if (isset($json['error'])) {
            throw new WhatsAppError((string) ($json['error']['message'] ?? 'Meta error'), (int) ($json['error']['code'] ?? 0));
        }
        if ($response->failed()) {
            throw new WhatsAppError("Meta HTTP {$response->status()}");
        }

        return $json;
    }
}
