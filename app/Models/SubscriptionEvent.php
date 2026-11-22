<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** One renewal result from the provider; order_ref is unique so a repeated webhook is ignored. */
class SubscriptionEvent extends Model
{
    use BelongsToTenant;

    protected $fillable = ['subscription_id', 'order_ref', 'type', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
