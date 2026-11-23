<?php

namespace App\WhatsApp;

use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * Finishes Embedded Signup (spec §9): trades the browser's code for the business token, checks
 * that the token really owns the WABA and number the browser named (so nobody can attach
 * someone else's ids), subscribes our app to the WABA, registers the number unless it is a
 * WhatsApp Business app number (coexistence), then queues the template creation.
 */
final class ConnectWhatsApp
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function handle(Tenant $tenant, string $code, string $wabaId, ?string $phoneNumberId, bool $coexistence): WhatsAppConnection
    {
        $phoneNumberId = filled($phoneNumberId) ? $phoneNumberId : null;
        if (! ctype_digit($wabaId) || ($phoneNumberId !== null && ! ctype_digit($phoneNumberId))) {
            throw new InvalidArgumentException('WhatsApp ids must be numeric.');
        }

        $token = $this->gateway->exchangeCode($code);
        $numbers = $this->gateway->phoneNumbers($wabaId, $token);
        $phone = $phoneNumberId !== null
            ? collect($numbers)->firstWhere('id', $phoneNumberId)
            : (count($numbers) === 1 ? $numbers[0] : null);
        if ($phone === null) {
            throw new WhatsAppError('The number does not belong to the connected account.');
        }

        $this->gateway->subscribeApp($wabaId, $token);
        if (! $coexistence) {
            $this->gateway->registerPhone($phone['id'], $token, str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT));
        }

        $connection = WhatsAppConnection::query()->firstOrNew();
        $connection->fill([
            'waba_id' => $wabaId,
            'phone_number_id' => $phone['id'],
            'display_phone' => $phone['display_phone_number'],
            'access_token' => $token,
            'coexistence' => $coexistence,
            'status' => 'connected',
            'last_error' => null,
            'templates' => [],
            'connected_at' => now(),
            'disconnected_at' => null,
        ]);

        try {
            $connection->save();
        } catch (UniqueConstraintViolationException) {
            throw new WhatsAppError('This WhatsApp account is already connected to another business.');
        }

        SyncTemplatesJob::dispatch($tenant->id);

        return $connection;
    }
}
