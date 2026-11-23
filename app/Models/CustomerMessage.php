<?php

namespace App\Models;

use App\Messaging\MessageKind;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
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

    /** Messages sent from the platform's number this month, counted from the 1st in the tenant's time zone. */
    public static function platformCountThisMonth(Tenant $tenant): int
    {
        return self::query()->where('channel', 'platform')->where('status', '!=', 'failed')
            ->where('created_at', '>=', CarbonImmutable::now($tenant->timezone)->startOfMonth()->utc())
            ->count();
    }
}
