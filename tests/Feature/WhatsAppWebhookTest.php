<?php

use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Esnaf\Pages\EditPage;
use App\Filament\Esnaf\Pages\Today;
use App\Models\CustomerMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(fn () => config(['whatsapp.app_secret' => 'app-secret', 'whatsapp.webhook_verify_token' => 'verify-me']));

/** Posts a Meta-style webhook body, signed unless told otherwise. */
function hook(array $payload, ?string $signature = null)
{
    $body = json_encode($payload);

    return test()->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
    ], $body);
}

function change(string $wabaId, string $field, array $value): array
{
    return ['object' => 'whatsapp_business_account', 'entry' => [['id' => $wabaId, 'changes' => [['field' => $field, 'value' => $value]]]]];
}

/** @return array{0: Tenant, 1: WhatsAppConnection} */
function connectedTenant(array $attributes = []): array
{
    [$tenant] = bookingFixture();
    $connection = app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::factory()->create($attributes));

    return [$tenant, $connection];
}

it('answers the verification challenge only with the right token', function () {
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')
        ->assertOk()->assertSeeText('12345');
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')->assertForbidden();
});

it('rejects a bad signature', function () {
    [, $connection] = connectedTenant(['waba_id' => '111']);

    hook(change('111', 'account_update', ['event' => 'PARTNER_REMOVED']), 'sha256=00')->assertUnauthorized();
    hook(change('111', 'account_update', ['event' => 'PARTNER_REMOVED']), '')->assertUnauthorized();

    expect(app(CurrentTenant::class)->run(Tenant::find($connection->tenant_id), fn () => $connection->fresh()->status))->toBe('connected');
});

it('updates message status and never goes backwards', function () {
    [$tenant] = connectedTenant(['waba_id' => '111']);
    $message = app(CurrentTenant::class)->run($tenant, fn () => CustomerMessage::factory()->create([
        'customer_id' => $tenant->customers()->value('id'), 'provider_message_id' => 'wamid.A', 'status' => 'sent',
    ]));
    $status = fn (string $s) => hook(change('111', 'messages', ['statuses' => [['id' => 'wamid.A', 'status' => $s]]]))->assertOk();

    $status('read');
    $status('delivered');

    expect(app(CurrentTenant::class)->run($tenant, fn () => $message->fresh()->status))->toBe('read');
});

it('marks the connection broken on partner removal', function () {
    [$tenant, $connection] = connectedTenant(['waba_id' => '111']);

    hook(change('111', 'account_update', ['event' => 'PARTNER_REMOVED']))->assertOk();

    $connection = app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh());
    expect($connection->status)->toBe('disconnected')->and($connection->last_error)->toBe('PARTNER_REMOVED');
});

it('changes only the tenant that owns the WABA', function () {
    [$a, $connectionA] = connectedTenant(['waba_id' => '111']);
    [$b, $connectionB] = connectedTenant(['waba_id' => '222']);

    hook(change('111', 'account_update', ['event' => 'ACCOUNT_DELETED']))->assertOk();
    hook(change('999', 'account_update', ['event' => 'ACCOUNT_DELETED']))->assertOk(); // unknown WABA: ignored

    expect(app(CurrentTenant::class)->run($a, fn () => $connectionA->fresh()->status))->toBe('disconnected')
        ->and(app(CurrentTenant::class)->run($b, fn () => $connectionB->fresh()->status))->toBe('connected');
});

it('stores template approvals', function () {
    [$tenant, $connection] = connectedTenant(['waba_id' => '111', 'templates' => ['bukla_randevu_onay:tr' => 'PENDING']]);

    hook(change('111', 'message_template_status_update', ['event' => 'REJECTED', 'message_template_name' => 'bukla_randevu_onay']))->assertOk();

    expect(app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh()->templates['bukla_randevu_onay:tr']))->toBe('REJECTED');
});

it('shows the broken connection banner in the esnaf panel', function () {
    [$tenant] = connectedTenant(['status' => 'disconnected', 'last_error' => 'PARTNER_REMOVED']);
    actAsEsnafFor($tenant);

    $this->get(EditPage::getUrl(tenant: $tenant))->assertOk()->assertSee(__('whatsapp.banner'), false);

    // Staff cannot open the WhatsApp page, so they do not get the banner pointing there.
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    $this->actingAs($staff)->get(Today::getUrl(tenant: $tenant))->assertOk()->assertDontSee(__('whatsapp.banner'), false);
});

it('lists broken connections for the superadmin', function () {
    [$broken] = connectedTenant(['status' => 'disconnected', 'last_error' => 'PARTNER_REMOVED']);
    [$fine] = connectedTenant();
    app(CurrentTenant::class)->clear();
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does (livewire tests skip middleware)
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'admin');

    livewire(ListTenants::class)
        ->assertCanSeeTableRecords([$broken, $fine])
        ->filterTable('whatsapp_broken')
        ->assertCanSeeTableRecords([$broken])->assertCanNotSeeTableRecords([$fine]);
});

it('keeps a template event to its own language', function () {
    [$tenant, $connection] = connectedTenant(['waba_id' => '111', 'templates' => ['bukla_randevu_onay:en' => 'PENDING']]);
    $tenant->update(['locale' => 'en']);
    $ready = fn () => $tenant->fresh()->whatsappReady('bukla_randevu_onay');

    hook(change('111', 'message_template_status_update', ['event' => 'APPROVED', 'message_template_name' => 'bukla_randevu_onay', 'message_template_language' => 'tr']))->assertOk();
    expect($ready())->toBeFalse()
        ->and(app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh()->templates))->toMatchArray(['bukla_randevu_onay:tr' => 'APPROVED', 'bukla_randevu_onay:en' => 'PENDING']);

    hook(change('111', 'message_template_status_update', ['event' => 'APPROVED', 'message_template_name' => 'bukla_randevu_onay', 'message_template_language' => 'en']))->assertOk();
    expect($ready())->toBeTrue();
});
