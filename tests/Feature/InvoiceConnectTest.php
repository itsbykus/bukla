<?php

use App\Enums\TenantStatus;
use App\Filament\Esnaf\Pages\InvoiceSettings;
use App\Invoicing\Connections;
use App\Invoicing\FakeInvoiceProvider;
use App\Invoicing\InvoiceError;
use App\Invoicing\InvoiceProvider;
use App\Invoicing\ParasutProvider;
use App\Models\InvoiceConnection;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Livewire\livewire;

function invoiceOwner(): array
{
    [$tenant] = bookingFixture();
    $owner = actAsEsnafFor($tenant);

    return [$tenant, $owner];
}

function connectParasut(Tenant $tenant): InvoiceConnection
{
    $redirect = test()->get(route('parasut.connect', ['tenant' => $tenant->slug]))->assertRedirect()->headers->get('Location');
    test()->get($redirect)->assertRedirect(InvoiceSettings::getUrl(tenant: $tenant));

    return app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::sole());
}

it('connects a Paraşüt company and stores encrypted tokens', function () {
    [$tenant] = invoiceOwner();

    $connection = connectParasut($tenant);

    expect([$connection->provider, $connection->status, $connection->company_id, $connection->company_name])->toBe(['parasut', 'connected', FakeInvoiceProvider::COMPANY_ID, FakeInvoiceProvider::COMPANY_NAME])
        ->and($connection->vat_rate)->toBe(20)->and($connection->auto_issue)->toBeTrue()
        ->and(app(CurrentTenant::class)->run($tenant, fn () => DB::table('invoice_connections')->value('refresh_token')))->toBeString()->not->toBe($connection->refresh_token); // encrypted at rest
    livewire(InvoiceSettings::class)->assertSee(FakeInvoiceProvider::COMPANY_NAME)->assertDontSee($connection->access_token);
});

it('shows a message instead of a server error when Paraşüt is unreachable on connect', function () {
    [$tenant] = invoiceOwner();
    app()->instance(InvoiceProvider::class, app(ParasutProvider::class));
    $asked = [];
    Http::fake(function ($request) use (&$asked) {
        $asked[] = $request->url();

        return str_contains($request->url(), '/openid-connect/token')
            ? Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 300])
            : throw new ConnectionException('timeout');
    });
    parse_str((string) parse_url((string) $this->get(route('parasut.connect', ['tenant' => $tenant->slug]))->headers->get('Location'), PHP_URL_QUERY), $q);

    $this->get(route('parasut.callback', ['state' => $q['state'], 'code' => 'code-1']))->assertRedirect(InvoiceSettings::getUrl(tenant: $tenant));

    expect(app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::count()))->toBe(0)
        ->and(collect($asked)->contains(fn (string $url) => str_contains($url, '/v4/me')))->toBeTrue(); // the API call failed, not the token
});

it('refuses a callback with a wrong state or for another tenant', function () {
    [$tenant] = invoiceOwner();
    $redirect = $this->get(route('parasut.connect', ['tenant' => $tenant->slug]))->headers->get('Location');

    $this->get(route('parasut.callback', ['state' => 'not-mine', 'code' => 'fake']))->assertForbidden();
    $this->get(route('parasut.callback', ['code' => 'fake']))->assertForbidden();

    // Another business the user is not in.
    [$other] = bookingFixture(['slug' => 'baska-isletme']);
    $this->get(route('parasut.connect', ['tenant' => $other->slug]))->assertForbidden();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::count()))->toBe(0);
});

it('refreshes an expired token and keeps the new refresh token', function () {
    [$tenant] = invoiceOwner();
    $connection = connectParasut($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $connection->update(['token_expires_at' => now()->subMinute()]));

    $token = app(CurrentTenant::class)->run($tenant, fn () => app(Connections::class)->accessToken($connection->fresh()));

    $fresh = app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh());
    expect($token)->toBe($fresh->access_token)->and($fresh->refresh_token)->not->toBe($connection->refresh_token)
        ->and($fresh->token_expires_at->isFuture())->toBeTrue();
});

it('marks the connection broken on invalid_grant', function () {
    [$tenant] = invoiceOwner();
    $connection = connectParasut($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $connection->update(['token_expires_at' => now()->subMinute()]));
    app(InvoiceProvider::class)->failNext('refresh', new InvoiceError('invalid_grant', 'invalid_grant', disconnects: true));

    expect(fn () => app(CurrentTenant::class)->run($tenant, fn () => app(Connections::class)->accessToken($connection->fresh())))->toThrow(InvoiceError::class);

    $fresh = app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh());
    expect($fresh->status)->toBe('disconnected')->and($fresh->last_error)->toContain('invalid_grant');
});

it('saves the VAT rate and auto issue, rejecting other rates', function () {
    [$tenant] = invoiceOwner();
    connectParasut($tenant);

    livewire(InvoiceSettings::class)->fillForm(['vat_rate' => 10, 'auto_issue' => false])->call('save')->assertHasNoFormErrors();
    livewire(InvoiceSettings::class)->fillForm(['vat_rate' => 18])->call('save')->assertHasFormErrors(['vat_rate']);

    $connection = app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::sole());
    expect($connection->vat_rate)->toBe(10)->and($connection->auto_issue)->toBeFalse();
});

it('disconnects and forgets the tokens', function () {
    [$tenant] = invoiceOwner();
    connectParasut($tenant);

    livewire(InvoiceSettings::class)->callAction('disconnect');

    $connection = app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::sole());
    expect($connection->status)->toBe('disconnected')->and($connection->access_token)->toBeNull()->and($connection->refresh_token)->toBeNull();
});

it('hides the page from staff', function () {
    [$tenant] = bookingFixture();
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);

    expect(InvoiceSettings::canAccess())->toBeFalse();
    $this->get(route('parasut.connect', ['tenant' => $tenant->slug]))->assertForbidden();
});

it('refuses to connect a suspended business', function () {
    [$tenant] = invoiceOwner();
    $tenant->changeStatus(TenantStatus::Suspended);

    $this->get(route('parasut.connect', ['tenant' => $tenant->slug]))->assertForbidden();
});

// Final review I1: another process refreshed first (rotating refresh token): use its tokens, do not disconnect.
it('uses tokens another process just refreshed instead of disconnecting', function () {
    [$tenant] = invoiceOwner();
    $stale = connectParasut($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $stale->update(['token_expires_at' => now()->subMinute()]));
    $stale = app(CurrentTenant::class)->run($tenant, fn () => $stale->fresh());
    // Meanwhile a web request refreshed and stored new tokens.
    app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::query()->update([
        'access_token' => encrypt('fresh-access', false), 'refresh_token' => encrypt('fresh-refresh', false), 'token_expires_at' => now()->addMinutes(5),
    ]));
    app(InvoiceProvider::class)->failNext('refresh', new InvoiceError('invalid_grant', 'invalid_grant', disconnects: true));

    $token = app(CurrentTenant::class)->run($tenant, fn () => app(Connections::class)->accessToken($stale));

    expect($token)->toBe('fresh-access')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InvoiceConnection::sole()->status))->toBe('connected');
});
