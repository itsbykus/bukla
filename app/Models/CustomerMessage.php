<?php

namespace App\Models;

use App\Messaging\MessageKind;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Every message to a customer and the channel it went out on; dedupe_key stops a repeat. */
class CustomerMessage extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'customer_id', 'appointment_id', 'order_id', 'kind', 'channel', 'status', 'provider_message_id', 'error',
        'dedupe_key', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['kind' => MessageKind::class, 'sent_at' => 'immutable_datetime'];
    }
}
