<?php

use App\Messaging\MessageKind;
use App\Models\CustomerMessage;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\FakeWhatsApp;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

it('keeps one connection per tenant and encrypts the token', function () {
    [$tenant] = bookingFixture();

    app(CurrentTenant::class)->run($tenant, function () {
        $connection = WhatsAppConnection::factory()->create(['access_token' => 'EAAG-secret']);

        expect(DB::table('whatsapp_connections')->value('access_token'))->not->toContain('EAAG-secret')
            ->and($connection->fresh()->access_token)->toBe('EAAG-secret')
            ->and(fn () => DB::transaction(fn () => WhatsAppConnection::factory()->create(['waba_id' => '999'])))
            ->toThrow(UniqueConstraintViolationException::class);
    });
});

it('refuses the same dedupe key twice in a tenant', function () {
    [$tenant, , , $customer] = bookingFixture();

    app(CurrentTenant::class)->run($tenant, function () use ($customer) {
        CustomerMessage::factory()->create(['customer_id' => $customer->id, 'dedupe_key' => 'confirmation:1']);

        expect(fn () => DB::transaction(fn () => CustomerMessage::factory()->create(['customer_id' => $customer->id, 'dedupe_key' => 'confirmation:1'])))
            ->toThrow(UniqueConstraintViolationException::class);
    });
});

it('binds the fake gateway by default and refuses it in production', function () {
    expect(app(WhatsAppGateway::class))->toBeInstanceOf(FakeWhatsApp::class);

    app()->detectEnvironment(fn () => 'production');
    app()->forgetInstance(WhatsAppGateway::class);

    expect(fn () => app(WhatsAppGateway::class))->toThrow(InvalidArgumentException::class);
});

it('knows when a template is ready to use', function () {
    [$tenant] = bookingFixture();
    $ready = fn () => $tenant->fresh()->whatsappReady('bukla_randevu_onay');

    expect($ready())->toBeFalse();

    $connection = app(CurrentTenant::class)->run($tenant, fn () => WhatsAppConnection::factory()->create(['templates' => ['bukla_randevu_onay:tr' => 'PENDING']]));
    expect($ready())->toBeFalse();

    app(CurrentTenant::class)->run($tenant, fn () => $connection->update(['templates' => ['bukla_randevu_onay:tr' => 'APPROVED']]));
    expect($ready())->toBeTrue();

    $tenant->update(['locale' => 'en']); // approved in Turkish only
    expect($ready())->toBeFalse();
    $tenant->update(['locale' => 'tr']);

    app(CurrentTenant::class)->run($tenant, fn () => $connection->update(['status' => 'disconnected']));
    expect($ready())->toBeFalse();
});

it('has a body for every template kind in Turkish', function () {
    foreach (MessageKind::cases() as $kind) {
        $body = __("whatsapp.templates.{$kind->value}");
        preg_match_all('/\{\{\d+\}\}/', $body, $vars);

        expect($body)->not->toBe("whatsapp.templates.{$kind->value}")
            ->and(count($vars[0]))->toBe(config("whatsapp.templates.{$kind->value}.params"))
            ->and(__("whatsapp.subjects.{$kind->value}"))->not->toBe("whatsapp.subjects.{$kind->value}");
    }
});
