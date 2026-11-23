<?php

namespace App\Google;

use Carbon\CarbonImmutable;

/**
 * Google Calendar for one staff member (spec §8): OAuth consent, busy times, and the events we write.
 * Every call except authUrl may throw GoogleError (isRevoked() when the user withdrew access).
 */
interface GoogleCalendar
{
    public const SCOPES = [
        'openid',
        'email',
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/calendar.freebusy',
    ];

    public function authUrl(string $state): string;

    /** @return array{refresh_token: string, email: string} */
    public function exchangeCode(string $code): array;

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> busy intervals (UTC) of the primary calendar */
    public function busy(string $refreshToken, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * Creates the event ($eventId null) or moves it. $event: summary, start, end (UTC), meet (bool).
     *
     * @param  array{summary: string, start: CarbonImmutable, end: CarbonImmutable, meet: bool}  $event
     * @return array{id: string, meet_url: ?string}
     */
    public function upsertEvent(string $refreshToken, ?string $eventId, array $event): array;

    /** A missing event (already deleted in Google) is not an error. */
    public function deleteEvent(string $refreshToken, string $eventId): void;
}
