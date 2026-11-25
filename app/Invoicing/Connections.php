<?php

namespace App\Invoicing;

use App\Models\InvoiceConnection;

/** Keeps a connection's short-lived access token fresh. Call inside the tenant's context. */
final class Connections
{
    public function __construct(private readonly InvoiceProvider $provider) {}

    public function accessToken(InvoiceConnection $connection): string
    {
        if (! $connection->isConnected()) {
            throw new InvoiceError('not connected', 'not_connected');
        }
        if ($connection->access_token !== null && $connection->token_expires_at?->isAfter(now()->addSeconds(30))) {
            return $connection->access_token;
        }

        try {
            $tokens = $this->provider->refresh((string) $connection->refresh_token);
        } catch (InvoiceError $e) {
            if ($e->disconnects) {
                $connection->update(['status' => 'disconnected', 'last_error' => mb_substr($e->providerCode.' '.$e->getMessage(), 0, 250)]);
            }

            throw $e;
        }
        $connection->update(['access_token' => $tokens->accessToken, 'refresh_token' => $tokens->refreshToken, 'token_expires_at' => $tokens->expiresAt]);

        return $tokens->accessToken;
    }
}
