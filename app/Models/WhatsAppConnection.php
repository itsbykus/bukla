<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The tenant's own WhatsApp number, connected with Embedded Signup (spec §9). One per tenant. */
class WhatsAppConnection extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'whatsapp_connections';

    protected $fillable = [
        'waba_id', 'phone_number_id', 'display_phone', 'access_token', 'coexistence', 'status', 'last_error',
        'templates', 'connected_at', 'disconnected_at',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'coexistence' => 'boolean',
            'templates' => 'array',
            'connected_at' => 'immutable_datetime',
            'disconnected_at' => 'immutable_datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected' && $this->access_token !== null;
    }
}
