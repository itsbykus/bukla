<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The tenant's paid Bukla plan. The provider stores the card and charges renewals. */
class Subscription extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'plan_code', 'interval', 'plan_price_id', 'status', 'provider', 'provider_subscription_ref', 'provider_customer_ref',
        'provider_token', 'current_period_end', 'cancel_at_period_end', 'past_due_since', 'last_failed_order_ref', 'last_retry_at',
        'provider_cancel_pending',
    ];

    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'status' => SubscriptionStatus::class,
            'current_period_end' => 'immutable_datetime',
            'cancel_at_period_end' => 'boolean',
            'provider_cancel_pending' => 'boolean',
            'past_due_since' => 'immutable_datetime',
            'last_retry_at' => 'immutable_datetime',
        ];
    }

    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_code', 'code');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }
}
