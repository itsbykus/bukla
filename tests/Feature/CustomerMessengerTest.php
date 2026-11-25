<?php

use App\Messaging\CustomerMessageMail;
use App\Messaging\CustomerMessenger;
use App\Messaging\MessageKind;
use App\Messaging\SendCustomerMessage;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\FakeWhatsApp;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

const CONFIRM_PARAMS = ['Zeynep', 'Kadir Berber', 'Saç kesimi', '25 Kasım Çarşamba 14.00', 'https://bukla.app/x'];

/** @return array{0: Tenant, 1: Customer} */
function messaging(string $plan, bool $connected = false, ?string $email = 'zeynep@example.com'): array
{
    [$tenant, , , $customer] = bookingFixture(['plan_code' => $plan]);
    app(CurrentTenant::class)->run($tenant, function () use ($customer, $connected, $email) {
        $customer->update(['phone' => '+905321234567', 'email' => $email]);
        if ($connected) {
            WhatsAppConnection::factory()->create(['phone_number_id' => '222', 'access_token' => 'tenant-token']);
        }
    });
    config(['whatsapp.platform' => ['waba_id' => '900', 'phone_number_id' => '901', 'token' => 'platform-token']]);

    return [$tenant, $customer];
}

function sendAs($tenant, $customer, ?string $key = null, MessageKind $kind = MessageKind::Confirmation): ?CustomerMessage
{
    return app(CurrentTenant::class)->run($tenant, fn () => app(CustomerMessenger::class)->send($kind, $customer, CONFIRM_PARAMS, dedupeKey: $key));
}

function fakeWa(): FakeWhatsApp
{
    return app(WhatsAppGateway::class);
}

it('sends from the tenant number when connected and the template is approved', function () {
    [$tenant, $customer] = messaging('baslangic', connected: true);

    $message = sendAs($tenant, $customer);

    expect($message->channel)->toBe('tenant')->and($message->status)->toBe('sent')->and($message->provider_message_id)->toBe('wamid.fake-1');
    $call = fakeWa()->callsTo('sendTemplate')[0];
    expect($call)->toMatchArray(['phoneNumberId' => '222', 'token' => 'tenant-token', 'to' => '+905321234567', 'template' => 'bukla_randevu_onay', 'locale' => 'tr', 'bodyParams' => CONFIRM_PARAMS]);
});

it('falls back to the platform number on Standart and counts it', function () {
    [$tenant, $customer] = messaging('standart');

    expect(sendAs($tenant, $customer)->channel)->toBe('platform')
        ->and(fakeWa()->callsTo('sendTemplate')[0]['phoneNumberId'])->toBe('901')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => CustomerMessage::platformCountThisMonth($tenant)))->toBe(1);
});

it('emails on Başlangıç and records email', function () {
    [$tenant, $customer] = messaging('baslangic');

    expect(sendAs($tenant, $customer)->channel)->toBe('email');
    Mail::assertSent(CustomerMessageMail::class, fn (CustomerMessageMail $mail) => $mail->hasTo('zeynep@example.com')
        && str_contains($mail->text, 'Kadir Berber') && str_contains($mail->text, 'https://bukla.app/x') && ! str_contains($mail->text, '{{'));
    expect(fakeWa()->callsTo('sendTemplate'))->toBe([]);
});

it('records none when there is no channel', function () {
    [$tenant, $customer] = messaging('baslangic', email: null);

    $message = sendAs($tenant, $customer);

    expect($message->channel)->toBe('none')->and($message->status)->toBe('failed')->and($message->error)->toBe('no_channel');
});

it('switches to email after the monthly platform limit', function () {
    [$tenant, $customer] = messaging('standart');
    Plan::where('code', 'standart')->update(['platform_whatsapp_monthly_limit' => 2]);

    $channels = array_map(fn () => sendAs($tenant, $customer)->channel, range(1, 3));

    expect($channels)->toBe(['platform', 'platform', 'email']);
});

it('never goes over the monthly platform limit', function () {
    [$tenant, $customer] = messaging('standart');
    Plan::where('code', 'standart')->update(['platform_whatsapp_monthly_limit' => 1]);
    $locked = false;
    DB::listen(function (QueryExecuted $q) use (&$locked) {
        $locked = $locked || (str_contains($q->sql, 'from "tenants"') && str_contains($q->sql, 'for update'));
    });

    $channels = [sendAs($tenant, $customer)->channel, sendAs($tenant, $customer)->channel];

    expect($channels)->toBe(['platform', 'email'])->and($locked)->toBeTrue();
});

it('marks the connection broken and retries on the next channel', function () {
    [$tenant, $customer] = messaging('standart', connected: true);
    fakeWa()->failNext('sendTemplate', 190);

    $message = sendAs($tenant, $customer);

    expect($message->channel)->toBe('platform')->and($message->status)->toBe('sent');
    $connection = app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::sole());
    expect($connection->status)->toBe('disconnected')->and($connection->last_error)->toContain('190');
});

it('keeps the connection on an ordinary failure', function () {
    [$tenant, $customer] = messaging('standart', connected: true);
    fakeWa()->failNext('sendTemplate', 131026);

    $message = sendAs($tenant, $customer);

    expect($message->channel)->toBe('tenant')->and($message->status)->toBe('failed')->and($message->error)->toContain('131026')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::sole()->status))->toBe('connected');
});

it('sends a dedupe key only once', function () {
    [$tenant, $customer] = messaging('baslangic', connected: true);

    $first = sendAs($tenant, $customer, 'confirmation:1');
    $second = sendAs($tenant, $customer, 'confirmation:1');

    expect($first)->not->toBeNull()->and($second)->toBeNull()->and(fakeWa()->callsTo('sendTemplate'))->toHaveCount(1);
});

it('runs the queued job inside the tenant', function () {
    [$tenant, $customer] = messaging('baslangic', connected: true);
    $job = serialize(new SendCustomerMessage($tenant->id, 'confirmation', $customer->id, CONFIRM_PARAMS, null, null, 'confirmation:9'));
    app(CurrentTenant::class)->clear();

    app()->call([unserialize($job), 'handle']);

    expect(app(CurrentTenant::class)->run($tenant, fn () => CustomerMessage::sole()->channel))->toBe('tenant');
});

// Security review: names typed by people must not become links or HTML in the e-mail (plain text shows them as typed).
it('sends the e-mail fallback as plain text', function () {
    $mail = new CustomerMessageMail('Randevun onaylandı', "Merhaba [tıkla](https://evil.example) <b>x</b>\nikinci satır", 'Kadir Berber');

    $rendered = $mail->render();

    expect($rendered)->not->toContain('<a ')->not->toContain('href')->toContain('<b>x</b>')
        ->toContain('[tıkla](https://evil.example)')->toContain('Kadir Berber');
});

// Final review: a crash mid-send (e.g. SMTP down) must leave the message free for the job's retry.
it('lets a retried job send after a crash', function () {
    [$tenant, $customer] = messaging('baslangic');
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

    expect(fn () => sendAs($tenant, $customer, 'confirmation:7'))->toThrow(RuntimeException::class);

    app()->forgetInstance('mail.manager'); // drop the mock, back to the real mailer, then fake it
    Mail::clearResolvedInstances();
    Mail::fake();
    expect(sendAs($tenant, $customer, 'confirmation:7')?->channel)->toBe('email');
});

// Meta 132001: the template does not exist in this language (e.g. not yet approved): the next channel still reaches the customer.
it('moves on to the next channel when the template is missing in this language', function () {
    [$tenant, $customer] = messaging('standart');
    fakeWa()->failNext('sendTemplate', 132001);

    $message = sendAs($tenant, $customer);

    expect($message->channel)->toBe('email')->and($message->status)->toBe('sent');
});
