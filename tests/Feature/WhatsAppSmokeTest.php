<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('refuses to run without the platform number', function () {
    config(['whatsapp.platform' => ['waba_id' => null, 'phone_number_id' => null, 'token' => null]]);

    $this->artisan('bukla:whatsapp-smoke', ['to' => '+905321234567'])->assertFailed();
});

it('sends a confirmation and an OTP through the Cloud API', function () {
    config(['whatsapp.platform' => ['waba_id' => '900', 'phone_number_id' => '901', 'token' => 'tok']]);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.S']]])]);

    $this->artisan('bukla:whatsapp-smoke', ['to' => '+905321234567'])->assertSuccessful()->expectsOutputToContain('wamid.S');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r['template']['name'] === 'bukla_dogrulama_kodu');
});
