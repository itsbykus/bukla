<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A tenant's own Paraşüt company for e-arşiv invoices (Faz 10). One per tenant; tokens never leave the server. */
class InvoiceConnection extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'provider', 'company_id', 'company_name', 'access_token', 'refresh_token', 'token_expires_at',
        'vat_rate', 'auto_issue', 'status', 'last_error', 'connected_at',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'vat_rate' => 'integer',
            'auto_issue' => 'boolean',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected' && $this->refresh_token !== null;
    }
}
