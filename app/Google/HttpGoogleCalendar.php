<?php

namespace App\Google;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google OAuth 2.0 + Calendar v3 over HTTP (no SDK). Not yet tried against Google: see
 * `php artisan bukla:google-smoke` for what to check once the OAuth client exists.
 */
final class HttpGoogleCalendar implements GoogleCalendar
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const CALENDAR = 'https://www.googleapis.com/calendar/v3';

    public function authUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('google.callback'),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code): array
    {
        $body = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => route('google.callback')]);
        if (empty($body['refresh_token'])) {
            throw new GoogleError('no refresh_token in the code exchange');
        }
        // The id_token comes straight from Google's token endpoint over TLS: its payload is enough here.
        $claims = json_decode((string) base64_decode(strtr(explode('.', (string) ($body['id_token'] ?? ''))[1] ?? '', '-_', '+/')), true);

        return ['refresh_token' => (string) $body['refresh_token'], 'email' => (string) ($claims['email'] ?? '')];
    }

    public function busy(string $refreshToken, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $body = $this->call($refreshToken, 'post', '/freeBusy', [
            'timeMin' => $from->utc()->toIso8601ZuluString(), 'timeMax' => $to->utc()->toIso8601ZuluString(), 'items' => [['id' => 'primary']],
        ])->json();

        return array_map(fn (array $b) => [CarbonImmutable::parse($b['start'])->utc(), CarbonImmutable::parse($b['end'])->utc()],
            $body['calendars']['primary']['busy'] ?? []);
    }

    public function upsertEvent(string $refreshToken, ?string $eventId, array $event): array
    {
        $payload = [
            'summary' => $event['summary'],
            'start' => ['dateTime' => $event['start']->utc()->toIso8601ZuluString()],
            'end' => ['dateTime' => $event['end']->utc()->toIso8601ZuluString()],
        ];
        if ($event['meet'] && $eventId === null) {
            $payload['conferenceData'] = ['createRequest' => ['requestId' => (string) Str::uuid(), 'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]];
        }

        $body = $eventId === null
            ? $this->call($refreshToken, 'post', '/calendars/primary/events?conferenceDataVersion=1', $payload)->json()
            : $this->call($refreshToken, 'patch', '/calendars/primary/events/'.rawurlencode($eventId).'?conferenceDataVersion=1', $payload)->json();

        return ['id' => (string) $body['id'], 'meet_url' => $body['hangoutLink'] ?? null];
    }

    public function deleteEvent(string $refreshToken, string $eventId): void
    {
        $this->call($refreshToken, 'delete', '/calendars/primary/events/'.rawurlencode($eventId), [], allowMissing: true);
    }

    /** @param array<string, mixed> $data */
    private function call(string $refreshToken, string $method, string $path, array $data, bool $allowMissing = false): Response
    {
        $response = Http::withToken($this->accessToken($refreshToken))->timeout(15)->asJson()->{$method}(self::CALENDAR.$path, $data);
        if ($response->successful() || ($allowMissing && in_array($response->status(), [404, 410], true))) {
            return $response;
        }

        throw new GoogleError("calendar {$method} {$path}: HTTP {$response->status()}");
    }

    private function accessToken(string $refreshToken): string
    {
        return Cache::remember('google-access:'.hash('sha256', $refreshToken), now()->addMinutes(50),
            fn () => (string) $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken])['access_token']);
    }

    /**
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    private function token(array $params): array
    {
        $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, $params + [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
        ]);
        if ($response->failed()) {
            throw new GoogleError('token: '.($response->json('error') ?? $response->status()), revoked: $response->json('error') === 'invalid_grant');
        }

        return $response->json();
    }
}
