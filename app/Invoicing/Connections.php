<?php

namespace App\Invoicing;

use App\Models\InvoiceConnection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a connection's short-lived access token fresh. Call inside the tenant's context. The refresh token
 * rotates, so refreshing happens under a row lock and re-reads the row first: a process that lost the race
 * uses the tokens the winner stored instead of refreshing with a spent token (and disconnecting by mistake).
 */
final class Connections
{
    public function __construct(private readonly InvoiceProvider $provider) {}

    public function accessToken(InvoiceConnection $connection): string
    {
        $result = DB::transaction(function () use ($connection) {
            $row = InvoiceConnection::query()->lockForUpdate()->find($connection->id);
            if ($row === null || ! $row->isConnected()) {
                return new InvoiceError('not connected', 'not_connected');
            }
            if ($row->access_token !== null && $row->token_expires_at?->isAfter(now()->addSeconds(30))) {
                return $row->access_token;
            }
            try {
                $tokens = $this->provider->refresh((string) $row->refresh_token);
            } catch (InvoiceError $e) {
                return $e;
            }
            $row->update(['access_token' => $tokens->accessToken, 'refresh_token' => $tokens->refreshToken, 'token_expires_at' => $tokens->expiresAt]);

            return $tokens->accessToken;
        });

        if ($result instanceof InvoiceError) {
            if ($result->disconnects) { // written after the transaction, so the rollback cannot undo it
                InvoiceConnection::query()->whereKey($connection->id)->update(['status' => 'disconnected', 'last_error' => mb_substr($result->providerCode.' '.$result->getMessage(), 0, 250)]);
            }

            throw $result;
        }

        return $result;
    }
}
