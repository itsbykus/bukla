<?php

use App\Filament\Esnaf\Pages\WhatsAppSettings;
use App\Models\CustomerMessage;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\FakeWhatsApp;
use App\WhatsApp\SyncTemplates;
use App\WhatsApp\SyncTemplatesJob;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Facades\Queue;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Queue::fake();
    [$this->tenant] = bookingFixture(['plan_code' => 'standart']);
    actAsEsnafFor($this->tenant);
});

function wa(): FakeWhatsApp
{
    return app(WhatsAppGateway::class);
}

it('connects a number and queues the templates', function () {
    wa()->owns('111', ['222']);

    livewire(WhatsAppSettings::class)->call('complete', 'code-1', '111', '222', false)
        ->assertHasNoErrors()->assertSee(__('whatsapp.status.connected', ['phone' => '+90 532 000 00 00']));

    $connection = WhatsAppConnection::sole();
    expect($connection->status)->toBe('connected')
        ->and($connection->phone_number_id)->toBe('222')
        ->and($connection->access_token)->toBe('token-for-code-1')
        ->and(wa()->callsTo('subscribeApp'))->toHaveCount(1)
        ->and(wa()->callsTo('registerPhone')[0]['pin'])->toMatch('/^\d{6}$/');
    Queue::assertPushed(SyncTemplatesJob::class, fn ($job) => $job->tenantId === $this->tenant->id);
});

it('connects a coexistence number without registering it', function () {
    wa()->owns('111', ['444']);

    livewire(WhatsAppSettings::class)->call('complete', 'code-1', '111', '', true)->assertHasNoErrors();

    expect(WhatsAppConnection::sole()->only('phone_number_id', 'coexistence'))->toBe(['phone_number_id' => '444', 'coexistence' => true])
        ->and(wa()->callsTo('registerPhone'))->toBe([]);
});

it('refuses ids that the exchanged token does not own', function () {
    wa()->owns('111', ['333']);

    livewire(WhatsAppSettings::class)->call('complete', 'code-1', '111', '222', false)
        ->assertNotified(__('whatsapp.errors.connect'));
    livewire(WhatsAppSettings::class)->call('complete', 'code-1', '111 OR 1=1', '222', false)
        ->assertNotified(__('whatsapp.errors.connect'));

    expect(WhatsAppConnection::count())->toBe(0)->and(wa()->callsTo('subscribeApp'))->toBe([]);
});

it('creates every customer template in the tenant language and stores their status', function () {
    app(CurrentTenant::class)->run($this->tenant, fn () => WhatsAppConnection::factory()->create(['templates' => []]));

    app(SyncTemplates::class)->forTenant($this->tenant);

    $created = wa()->callsTo('createTemplate');
    expect(array_column($created, 'name'))->toBe(['bukla_randevu_onay', 'bukla_randevu_hatirlatma', 'bukla_randevu_erteleme', 'bukla_randevu_iptal', 'bukla_dosya_teslim', 'bukla_odeme_linki', 'bukla_uyelik_yenileme', 'bukla_paket_bakiyesi'])
        ->and(array_unique(array_column($created, 'locale')))->toBe(['tr'])
        ->and($created[0]['body'])->toContain('{{5}}')->and($created[0]['paramCount'])->toBe(5)
        ->and(WhatsAppConnection::sole()->templates)->toHaveCount(8)->each->toBe('APPROVED');
});

it('saves reminder hours and rejects out of range values', function () {
    livewire(WhatsAppSettings::class)
        ->fillForm(['reminder_first' => 48, 'reminder_second' => null])->call('save')->assertHasNoFormErrors();
    expect($this->tenant->fresh()->reminder_hours)->toBe([48]);

    livewire(WhatsAppSettings::class)
        ->fillForm(['reminder_first' => 0, 'reminder_second' => 200])->call('save')
        ->assertHasFormErrors(['reminder_first', 'reminder_second']);
});

it('shows the plan rule and this month\'s count when not connected', function () {
    CustomerMessage::factory()->create(['customer_id' => $this->tenant->customers()->value('id'), 'channel' => 'platform']);

    livewire(WhatsAppSettings::class)->assertSee(__('whatsapp.rule.platform', ['count' => 1, 'limit' => 300]));

    $this->tenant->changePlan('baslangic');
    livewire(WhatsAppSettings::class)->assertSee(__('whatsapp.rule.email'));
});

it('disconnects and forgets the token', function () {
    app(CurrentTenant::class)->run($this->tenant, fn () => WhatsAppConnection::factory()->create());

    livewire(WhatsAppSettings::class)->callAction('disconnect');

    $connection = WhatsAppConnection::sole();
    expect($connection->status)->toBe('disconnected')->and($connection->access_token)->toBeNull();
});

it('hides the page from staff', function () {
    $staff = User::factory()->create();
    $staff->tenants()->attach($this->tenant, ['role' => 'staff']);
    $this->actingAs($staff);

    expect(WhatsAppSettings::canAccess())->toBeFalse();
    $this->get(WhatsAppSettings::getUrl(tenant: $this->tenant))->assertForbidden();
});
