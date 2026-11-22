<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A provider pricing plan for one package and period. Provider prices cannot change, so a new
 * price gets a new row; the old one stays for the subscribers already on it (is_current = false).
 */
class PlanPrice extends Model
{
    protected $fillable = [
        'plan_code', 'interval', 'price_minor', 'currency', 'provider', 'provider_product_ref', 'provider_plan_ref', 'is_current',
    ];

    protected function casts(): array
    {
        return ['interval' => BillingInterval::class, 'price_minor' => 'integer', 'is_current' => 'boolean'];
    }

    public function price(): Money
    {
        return Money::of($this->price_minor, $this->currency);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_code', 'code');
    }
}
