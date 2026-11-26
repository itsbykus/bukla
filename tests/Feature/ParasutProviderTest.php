<?php

use App\Invoicing\InvoiceDraft;
use App\Invoicing\InvoiceError;
use App\Invoicing\ParasutProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const PARASUT_TOKEN = 'https://id.parasut.com/realms/parasut/protocol/openid-connect/token';
const PARASUT_API = 'https://api.parasut.com/v4';

beforeEach(fn () => config(['invoicing.parasut.client_id' => 'bukla-client', 'invoicing.parasut.client_secret' => 'bukla-secret']));

it('builds the authorize URL with PKCE and offline access', function () {
    $url = app(ParasutProvider::class)->authUrl('state-1', 'challenge-1');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    expect($url)->toStartWith('https://id.parasut.com/realms/parasut/protocol/openid-connect/auth?')
        ->and($q)->toMatchArray([
            'client_id' => 'bukla-client', 'redirect_uri' => route('parasut.callback'), 'response_type' => 'code',
            'scope' => 'openid offline_access', 'state' => 'state-1', 'code_challenge' => 'challenge-1', 'code_challenge_method' => 'S256',
        ]);
});

it('exchanges the code with the verifier', function () {
    Http::fake([PARASUT_TOKEN => Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 300, 'token_type' => 'Bearer'])]);

    $tokens = app(ParasutProvider::class)->exchangeCode('code-1', 'verifier-1');

    Http::assertSent(fn (Request $r) => $r['grant_type'] === 'authorization_code' && $r['code'] === 'code-1' && $r['code_verifier'] === 'verifier-1'
        && $r['client_id'] === 'bukla-client' && $r['client_secret'] === 'bukla-secret' && $r['redirect_uri'] === route('parasut.callback'));
    expect($tokens->accessToken)->toBe('at-1')->and($tokens->refreshToken)->toBe('rt-1')
        ->and($tokens->expiresAt->diffInSeconds(now(), true))->toBeBetween(295, 300);
});

it('refreshes and returns the rotated refresh token', function () {
    Http::fake([PARASUT_TOKEN => Http::response(['access_token' => 'at-2', 'refresh_token' => 'rt-2', 'expires_in' => 300])]);

    $tokens = app(ParasutProvider::class)->refresh('rt-1');

    Http::assertSent(fn (Request $r) => $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'rt-1');
    expect($tokens->refreshToken)->toBe('rt-2');
});

it('turns invalid_grant into a disconnecting error', function () {
    Http::fake([PARASUT_TOKEN => Http::response(['error' => 'invalid_grant', 'error_description' => 'Session not active'], 400)]);

    try {
        app(ParasutProvider::class)->refresh('rt-1');
        $this->fail('no error');
    } catch (InvoiceError $e) {
        expect($e->disconnects)->toBeTrue();
    }
});

it('turns a network error on an api call into a retryable invoice error', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    try {
        app(ParasutProvider::class)->companies('at-1');
        $this->fail('no error');
    } catch (InvoiceError $e) {
        expect($e->providerCode)->toBe('network')->and($e->retryable)->toBeTrue()->and($e->disconnects)->toBeFalse();
    }
});

it('lists the user\'s companies', function () {
    Http::fake([PARASUT_API.'/me*' => Http::response([
        'data' => ['id' => '7', 'type' => 'users', 'relationships' => ['companies' => ['data' => [['id' => '115', 'type' => 'companies']]]]],
        'included' => [['id' => '115', 'type' => 'companies', 'attributes' => ['name' => 'Kadir Berber', 'is_active' => true]]],
    ])]);

    expect(app(ParasutProvider::class)->companies('at-1'))->toBe([['id' => '115', 'name' => 'Kadir Berber']]);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v4/me?include=companies') && $r->hasHeader('Authorization', 'Bearer at-1'));
});

function draft(): InvoiceDraft
{
    return new InvoiceDraft(
        externalKey: '0f8fad5b-d9cb-569f-a165-70867728950e', issueDate: '2027-01-04', contactName: 'Zeynep Kaya', contactEmail: 'zeynep@example.com',
        contactPhone: '+905321234567', lineDescription: '5 Seans Paketi', netUnitPrice: '375.0000', vatRate: 20,
        description: 'Bukla sipariş 01jd', saleUrl: 'https://bukla.app/kadirberber', paymentPlatform: 'iyzico',
    );
}

it('creates a person contact for the final consumer', function () {
    Http::fake([PARASUT_API.'/115/contacts' => Http::response(['data' => ['id' => '901', 'type' => 'contacts']], 201)]);

    expect(app(ParasutProvider::class)->createContact('at', '115', draft()))->toBe('901');
    Http::assertSent(fn (Request $r) => $r['data']['type'] === 'contacts' && $r['data']['attributes']['contact_type'] === 'person'
        && $r['data']['attributes']['account_type'] === 'customer' && $r['data']['attributes']['tax_number'] === '11111111111'
        && $r['data']['attributes']['name'] === 'Zeynep Kaya' && $r['data']['attributes']['email'] === 'zeynep@example.com');
});

it('treats an empty id as an error', function () {
    Http::fake([PARASUT_API.'/115/contacts' => Http::response(['data' => []], 201)]);

    // Not retried: a contact has no idempotency key, so each retry would open another one.
    expect(fn () => app(ParasutProvider::class)->createContact('at', '115', draft()))->toThrow(fn (InvoiceError $e) => expect($e->retryable)->toBeFalse());
});

it('creates a sales invoice with a description line and the external key', function () {
    Http::fake([PARASUT_API.'/115/sales_invoices' => Http::response(['data' => ['id' => '555', 'type' => 'sales_invoices']], 201)]);

    expect(app(ParasutProvider::class)->createSalesInvoice('at', '115', '901', draft()))->toBe('555');
    Http::assertSent(function (Request $r) {
        $d = $r['data'];
        $line = $d['relationships']['details']['data'][0]['attributes'];

        return $d['attributes']['item_type'] === 'invoice' && $d['attributes']['issue_date'] === '2027-01-04' && $d['attributes']['currency'] === 'TRL'
            && $d['relationships']['contact']['data']['id'] === '901'
            && $line === ['quantity' => 1, 'unit_price' => '375.0000', 'vat_rate' => 20, 'description' => '5 Seans Paketi']
            && $d['relationships']['external_reference_key']['data']['attributes']['key'] === '0f8fad5b-d9cb-569f-a165-70867728950e';
    });
});

it('returns the existing sales invoice when the external key was used before', function () {
    Http::fake([PARASUT_API.'/115/sales_invoices' => Http::response(['errors' => [['title' => 'duplicate']], 'meta' => ['sales_invoice_id' => 555]], 422)]);

    expect(app(ParasutProvider::class)->createSalesInvoice('at', '115', '901', draft()))->toBe('555');
});

it('starts an e-archive with the internet sale details', function () {
    Http::fake([PARASUT_API.'/115/e_archives' => Http::response(['data' => ['id' => 'job-7', 'type' => 'trackable_jobs']], 202)]);

    expect(app(ParasutProvider::class)->startEArchive('at', '115', '555', draft()))->toBe('job-7');
    Http::assertSent(fn (Request $r) => $r['data']['type'] === 'e_archives'
        && $r['data']['relationships']['sales_invoice']['data']['id'] === '555'
        && $r['data']['attributes']['internet_sale'] === ['url' => 'https://bukla.app/kadirberber', 'payment_type' => 'KREDIKARTI/BANKAKARTI', 'payment_platform' => 'iyzico', 'payment_date' => '2027-01-04']);
});

it('reads the job status and the active document', function () {
    Http::fake([
        PARASUT_API.'/115/trackable_jobs/job-7' => Http::response(['data' => ['id' => 'job-7', 'attributes' => ['status' => 'error', 'errors' => ['VKN hatalı']]]]),
        PARASUT_API.'/115/sales_invoices/555*' => Http::response([
            'data' => ['id' => '555', 'relationships' => ['active_e_document' => ['data' => ['id' => '77', 'type' => 'e_archives']]]],
            'included' => [['id' => '77', 'type' => 'e_archives', 'attributes' => ['invoice_number' => 'GIB2027000000001']]],
        ]),
    ]);

    expect(app(ParasutProvider::class)->jobStatus('at', '115', 'job-7'))->toBe(['status' => 'error', 'errors' => ['VKN hatalı']])
        ->and(app(ParasutProvider::class)->activeDocument('at', '115', '555'))->toBe(['id' => '77', 'number' => 'GIB2027000000001']);
});

it('returns no PDF link until it is ready', function () {
    Http::fakeSequence(PARASUT_API.'/115/e_archives/77/pdf')
        ->pushStatus(204)
        ->push(['data' => ['attributes' => ['url' => 'https://files.parasut.com/x.pdf', 'expires_at' => '2027-01-04T12:00:00+03:00']]]);

    expect(app(ParasutProvider::class)->pdfUrl('at', '115', '77'))->toBeNull()
        ->and(app(ParasutProvider::class)->pdfUrl('at', '115', '77'))->toBe('https://files.parasut.com/x.pdf');
});
