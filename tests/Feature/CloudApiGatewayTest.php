<?php

use App\WhatsApp\CloudApiGateway;
use App\WhatsApp\WebhookSignature;
use App\WhatsApp\WhatsAppError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => config([
    'whatsapp.graph_version' => 'v23.0', 'whatsapp.app_id' => 'app-1', 'whatsapp.app_secret' => 'secret-1',
]));

function graph(): CloudApiGateway
{
    return CloudApiGateway::fromConfig();
}

it('sends a template with body parameters to a number without the plus', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    $id = graph()->sendTemplate('222', 'tok', '+905321234567', 'bukla_randevu_onay', 'tr', ['Zeynep', 'Kadir Berber']);

    expect($id)->toBe('wamid.1');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v23.0/222/messages'
        && $r->hasHeader('Authorization', 'Bearer tok')
        && $r['to'] === '905321234567' && $r['type'] === 'template'
        && $r['template']['name'] === 'bukla_randevu_onay' && $r['template']['language']['code'] === 'tr'
        && $r['template']['components'] === [['type' => 'body', 'parameters' => [
            ['type' => 'text', 'text' => 'Zeynep'], ['type' => 'text', 'text' => 'Kadir Berber'],
        ]]]);
});

it('adds the copy code button for an authentication template', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.2']]])]);

    graph()->sendTemplate('222', 'tok', '+905321234567', 'bukla_dogrulama_kodu', 'tr', ['123456'], '123456');

    Http::assertSent(fn (Request $r) => $r['template']['components'][1] === [
        'type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => '123456']],
    ]);
});

it('exchanges the signup code for a token', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['access_token' => 'biz-token'])]);

    expect(graph()->exchangeCode('code-1'))->toBe('biz-token');
    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://graph.facebook.com/v23.0/oauth/access_token')
        && $r['client_id'] === 'app-1' && $r['client_secret'] === 'secret-1' && $r['code'] === 'code-1');
});

it('lists, subscribes and registers with the documented paths', function () {
    Http::fake([
        'graph.facebook.com/v23.0/111/phone_numbers*' => Http::response(['data' => [['id' => '222', 'display_phone_number' => '+90 532 111 22 33']]]),
        'graph.facebook.com/*' => Http::response(['success' => true]),
    ]);

    expect(graph()->phoneNumbers('111', 'tok'))->toBe([['id' => '222', 'display_phone_number' => '+90 532 111 22 33']]);
    graph()->subscribeApp('111', 'tok');
    graph()->registerPhone('222', 'tok', '123456');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://graph.facebook.com/v23.0/111/subscribed_apps');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v23.0/222/register'
        && $r['messaging_product'] === 'whatsapp' && $r['pin'] === '123456');
});

it('creates a utility template with example values and an authentication template with an OTP button', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => 't1', 'status' => 'PENDING'])]);

    expect(graph()->createTemplate('111', 'tok', 'bukla_randevu_iptal', 'UTILITY', 'tr', 'Merhaba {{1}}, {{2}}', 2))->toBe('PENDING');
    graph()->createTemplate('111', 'tok', 'bukla_dogrulama_kodu', 'AUTHENTICATION', 'tr', '{{1}} kodun', 1);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v23.0/111/message_templates'
        && $r['name'] === 'bukla_randevu_iptal' && $r['category'] === 'UTILITY' && $r['language'] === 'tr'
        && $r['components'][0]['type'] === 'BODY' && $r['components'][0]['text'] === 'Merhaba {{1}}, {{2}}'
        && count($r['components'][0]['example']['body_text'][0]) === 2);
    Http::assertSent(fn (Request $r) => $r['category'] === 'AUTHENTICATION'
        && $r['components'][1]['buttons'][0] === ['type' => 'OTP', 'otp_type' => 'COPY_CODE']);
});

it('turns a Meta error into WhatsAppError and knows which codes disconnect', function () {
    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 401)
        ->push(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400)
        ->push('down', 503)]);

    $errors = [];
    foreach (range(1, 3) as $i) {
        try {
            graph()->sendTemplate('222', 'tok', '+905321234567', 'x', 'tr', []);
        } catch (WhatsAppError $e) {
            $errors[] = [$e->metaCode, $e->disconnects()];
        }
    }

    expect($errors)->toBe([[190, true], [131026, false], [0, false]]);
});

it('checks the webhook signature over the raw body', function () {
    $body = '{"object":"whatsapp_business_account"}';
    $good = 'sha256='.hash_hmac('sha256', $body, 'secret-1');

    expect(WebhookSignature::valid($body, $good, 'secret-1'))->toBeTrue()
        ->and(WebhookSignature::valid($body, substr($good, 0, -1).'0', 'secret-1'))->toBeFalse()
        ->and(WebhookSignature::valid($body, null, 'secret-1'))->toBeFalse()
        ->and(WebhookSignature::valid($body, $good, ''))->toBeFalse();
});

// Security review: a transport error must not carry the app secret from the query string.
it('never puts the transport error text, with the app secret, into the error', function () {
    Http::fake(fn () => throw new ConnectionException(
        'cURL error 28: timeout for https://graph.facebook.com/v23.0/oauth/access_token?client_secret=secret-1&code=c'));

    try {
        graph()->exchangeCode('c');
        $this->fail('expected an error');
    } catch (WhatsAppError $e) {
        expect($e->getMessage())->not->toContain('secret-1')->and($e->metaCode)->toBe(0);
    }
});

it('sends a free text message', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T1']]])]);

    expect(graph()->sendText('222', 'tok', '+905321234567', 'Merhaba'))->toBe('wamid.T1');
    Http::assertSent(fn ($r) => $r['to'] === '905321234567' && $r['type'] === 'text' && $r['text']['body'] === 'Merhaba');
});
