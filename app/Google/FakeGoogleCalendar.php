<?php

namespace App\Google;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local development and tests: consent answers at once; busy times and events live in memory. */
final class FakeGoogleCalendar implements GoogleCalendar
{
    public const EMAIL = 'takvim@example.test';

    /** @var list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
    public array $busy = [];

    /** @var array<string, array{summary: string, start: CarbonImmutable, end: CarbonImmutable, meet: bool}> */
    public array $events = [];

    public bool $revoked = false;

    public function authUrl(string $state): string
    {
        return route('google.callback', ['state' => $state, 'code' => 'fake-code']);
    }

    public function exchangeCode(string $code): array
    {
        $this->guard();

        return ['refresh_token' => 'fake-refresh-'.Str::random(12), 'email' => self::EMAIL];
    }

    public function busy(string $refreshToken, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->guard();

        return array_values(array_filter($this->busy, fn (array $b) => $b[1] > $from && $b[0] < $to));
    }

    public function upsertEvent(string $refreshToken, ?string $eventId, array $event): array
    {
        $this->guard();
        $id = $eventId ?? 'evt-'.Str::lower(Str::random(10));
        $this->events[$id] = $event;

        return ['id' => $id, 'meet_url' => $event['meet'] ? "https://meet.google.com/{$id}" : null];
    }

    public function deleteEvent(string $refreshToken, string $eventId): void
    {
        $this->guard();
        unset($this->events[$eventId]);
    }

    private function guard(): void
    {
        if ($this->revoked) {
            throw new GoogleError('invalid_grant', revoked: true);
        }
    }
}
