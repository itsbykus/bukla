<?php

use App\Invoicing\InvoiceError;
use App\Invoicing\ParasutProvider;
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

it('lists the user\'s companies', function () {
    Http::fake([PARASUT_API.'/me*' => Http::response([
        'data' => ['id' => '7', 'type' => 'users', 'relationships' => ['companies' => ['data' => [['id' => '115', 'type' => 'companies']]]]],
        'included' => [['id' => '115', 'type' => 'companies', 'attributes' => ['name' => 'Kadir Berber', 'is_active' => true]]],
    ])]);

    expect(app(ParasutProvider::class)->companies('at-1'))->toBe([['id' => '115', 'name' => 'Kadir Berber']]);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v4/me?include=companies') && $r->hasHeader('Authorization', 'Bearer at-1'));
});
