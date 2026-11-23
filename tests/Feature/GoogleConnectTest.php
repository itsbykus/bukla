<?php

use App\Filament\Esnaf\Pages\GoogleCalendarSettings;
use App\Google\FakeGoogleCalendar;
use App\Google\GoogleCalendar;
use App\Google\HttpGoogleCalendar;
use App\Models\GoogleConnection;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;

use function Pest\Livewire\livewire;

/** The owner, linked to the fixture's staff member, signed in to the panel. */
function googleOwner(): array
{
    [$tenant, $staff] = bookingFixture();
    $owner = actAsEsnafFor($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $staff->update(['user_id' => $owner->id]));

    return [$tenant, $staff, $owner];
}

function connectUrl(Tenant $tenant): string
{
    return route('google.connect', ['tenant' => $tenant->slug]);
}

it('connects the signed-in user\'s Google account to their staff member', function () {
    [$tenant, $staff] = googleOwner();

    $redirect = $this->get(connectUrl($tenant))->assertRedirect()->headers->get('Location');
    expect($redirect)->toContain('/panel/google/donus')->toContain('state='); // the fake provider answers at once

    $this->get($redirect)->assertRedirect(GoogleCalendarSettings::getUrl(tenant: $tenant));

    $connection = app(CurrentTenant::class)->run($tenant, fn () => GoogleConnection::sole());
    expect([$connection->staff_member_id, $connection->status, $connection->google_email])->toBe([$staff->id, 'connected', FakeGoogleCalendar::EMAIL])
        ->and($connection->refresh_token)->toStartWith('fake-refresh-')
        ->and(DB::table('google_connections')->value('refresh_token'))->not->toStartWith('fake-refresh-'); // encrypted at rest

    livewire(GoogleCalendarSettings::class)->assertSee(FakeGoogleCalendar::EMAIL)->assertDontSee($connection->refresh_token);
});

it('refuses a callback with a wrong state', function () {
    [$tenant] = googleOwner();
    $this->get(connectUrl($tenant));

    $this->get(route('google.callback', ['state' => 'not-mine', 'code' => 'fake-code']))->assertForbidden();
    $this->get(route('google.callback', ['code' => 'fake-code']))->assertForbidden();

    expect(app(CurrentTenant::class)->run($tenant, fn () => GoogleConnection::count()))->toBe(0);
});

it('refuses to connect without a linked staff member', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);

    $this->get(connectUrl($tenant))->assertForbidden();
});

it('refuses to connect to a business the user is not in', function () {
    [$other] = bookingFixture();
    googleOwner();

    $this->get(connectUrl($other))->assertForbidden();
});

it('disconnects and forgets the token', function () {
    [$tenant, $staff] = googleOwner();
    $this->get($this->get(connectUrl($tenant))->headers->get('Location'));

    livewire(GoogleCalendarSettings::class)->callAction('disconnect');

    expect(app(CurrentTenant::class)->run($tenant, fn () => GoogleConnection::count()))->toBe(0);
});

it('lets staff connect their own calendar', function () {
    [$tenant, $staff] = bookingFixture();
    $user = User::factory()->create();
    $user->tenants()->attach($tenant, ['role' => 'staff']);
    app(CurrentTenant::class)->run($tenant, fn () => $staff->update(['user_id' => $user->id]));
    $this->actingAs($user);

    $this->get($this->get(connectUrl($tenant))->headers->get('Location'));

    expect(app(CurrentTenant::class)->run($tenant, fn () => GoogleConnection::sole()->staff_member_id))->toBe($staff->id);
});

it('builds the Google consent address with offline access', function () {
    config(['services.google.client_id' => 'client-1', 'services.google.client_secret' => 'secret']);
    $url = app(HttpGoogleCalendar::class)->authUrl('state-1');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($query)->toMatchArray(['client_id' => 'client-1', 'response_type' => 'code', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => 'state-1'])
        ->and($query['redirect_uri'])->toBe(route('google.callback'))
        ->and(explode(' ', $query['scope']))->toContain('https://www.googleapis.com/auth/calendar.events', 'https://www.googleapis.com/auth/calendar.freebusy');
});

it('binds the fake calendar outside production only', function () {
    expect(app(GoogleCalendar::class))->toBeInstanceOf(FakeGoogleCalendar::class);
});
