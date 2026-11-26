<?php

use App\Assistant\AnswerCustomerJob;
use App\Filament\Esnaf\Pages\WhatsAppSettings;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Queue::fake();
    config(['whatsapp.app_secret' => 'app-secret']);
});

/** A Profesyonel tenant with its own number connected (assistant on unless told). @return array{0: Tenant, 1: WhatsAppConnection} */
function assistantTenant(string $plan = 'profesyonel', bool $aiEnabled = true, string $status = 'connected'): array
{
    [$tenant] = bookingFixture(['plan_code' => $plan]);
    $connection = app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::factory()->create([
        'waba_id' => '111', 'phone_number_id' => '222', 'ai_enabled' => $aiEnabled, 'status' => $status,
    ]));

    return [$tenant, $connection];
}

/** Meta's webhook for one inbound message (signed like Meta signs it). */
function inbound(string $id = 'wamid.IN1', ?string $text = 'Yarın 15.00 boş musunuz?', string $type = 'text', ?string $phoneNumberId = '222')
{
    $message = ['from' => '905321234567', 'id' => $id, 'timestamp' => '1798000000', 'type' => $type]
        + ($type === 'text' ? ['text' => ['body' => $text]] : [$type => ['id' => 'media-1']]);
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111', 'changes' => [[
        'field' => 'messages',
        'value' => ['messaging_product' => 'whatsapp'] + ($phoneNumberId === null ? [] : ['metadata' => ['phone_number_id' => $phoneNumberId]]) + ['contacts' => [['wa_id' => '905321234567', 'profile' => ['name' => 'Zeynep']]], 'messages' => [$message]],
    ]]]]]);

    return test()->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
    ], $body);
}

function aiMessages(Tenant $tenant)
{
    return app(CurrentTenant::class)->run($tenant, fn () => AiMessage::query()->orderBy('id')->get());
}

it('stores a customer text and queues an answer', function () {
    [$tenant] = assistantTenant();

    inbound()->assertOk();

    $messages = aiMessages($tenant);
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->only(['role', 'body', 'wa_message_id']))->toBe(['role' => 'customer', 'body' => 'Yarın 15.00 boş musunuz?', 'wa_message_id' => 'wamid.IN1'])
        ->and(app(CurrentTenant::class)->run($tenant, fn () => AiConversation::sole()->phone))->toBe('+905321234567')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => DB::table('ai_messages')->value('body')))->toBeString()->not->toContain('boş musunuz'); // encrypted at rest
    Queue::assertPushed(AnswerCustomerJob::class, fn (AnswerCustomerJob $job) => $job->tenantId === $tenant->id && $job->messageId === $messages[0]->id && $job->conversationId === $messages[0]->ai_conversation_id);
});

it('ignores customer messages sent to another number of the same business account', function () {
    [$tenant] = assistantTenant();

    inbound(phoneNumberId: '333')->assertOk();

    expect(aiMessages($tenant))->toHaveCount(0);
    Queue::assertNotPushed(AnswerCustomerJob::class);
});

it('still answers when the payload has no metadata', function () {
    [$tenant] = assistantTenant();

    inbound(phoneNumberId: null)->assertOk();

    expect(aiMessages($tenant))->toHaveCount(1);
    Queue::assertPushed(AnswerCustomerJob::class, 1);
});

it('ignores a message delivered twice', function () {
    [$tenant] = assistantTenant();

    inbound()->assertOk();
    inbound()->assertOk();

    expect(aiMessages($tenant))->toHaveCount(1);
    Queue::assertPushed(AnswerCustomerJob::class, 1);
});

it('stays silent below Profesyonel or when turned off', function (string $plan, bool $on, string $status) {
    [$tenant] = assistantTenant($plan, $on, $status);

    inbound()->assertOk();

    expect(aiMessages($tenant))->toHaveCount(0);
    Queue::assertNothingPushed();
})->with([
    'standart' => ['standart', true, 'connected'],
    'turned off' => ['profesyonel', false, 'connected'],
    'number broken' => ['profesyonel', true, 'disconnected'],
]);

it('does not answer a paused conversation', function () {
    [$tenant] = assistantTenant();
    app(CurrentTenant::class)->run($tenant, fn () => AiConversation::create(['phone' => '+905321234567', 'paused_until' => now()->addHour()]));

    inbound()->assertOk();

    expect(aiMessages($tenant))->toHaveCount(1);
    Queue::assertNothingPushed();
});

it('queues an answer for a non-text message too', function () {
    [$tenant] = assistantTenant();

    inbound('wamid.IMG', null, 'image')->assertOk();

    expect(aiMessages($tenant)[0]->body)->toBe('[image]')->and(aiMessages($tenant)[0]->wa_message_id)->toBe('wamid.IMG');
    Queue::assertPushed(AnswerCustomerJob::class);
});

// Final review I5: a reaction (👍 to "shall I book it?") is not a message to answer.
it('ignores reactions and unsupported messages', function () {
    [$tenant] = assistantTenant();

    inbound('wamid.R', null, 'reaction')->assertOk();
    inbound('wamid.U', null, 'unsupported')->assertOk();

    expect(aiMessages($tenant))->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('turns the assistant on from the WhatsApp page on Profesyonel only', function () {
    [$tenant, $connection] = assistantTenant(aiEnabled: false);
    actAsEsnafFor($tenant);

    livewire(WhatsAppSettings::class)->fillForm(['ai_enabled' => true])->call('save')->assertHasNoFormErrors();
    expect(app(CurrentTenant::class)->run($tenant, fn () => $connection->fresh()->ai_enabled))->toBeTrue();

    $tenant->changePlan('standart');
    livewire(WhatsAppSettings::class)->assertFormFieldIsHidden('ai_enabled');
});
