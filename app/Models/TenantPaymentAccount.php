<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A Profesyonel tenant's own payment account (spec §10): no marketplace split, no commission.
 * One row per provider (iyzico: api_key + secret_key; PayTR: merchant_id + api_key = merchant_key +
 * secret_key = merchant_salt); only the active one takes new orders. Removing it keeps the row
 * (removed_at): orders opened with these keys are refunded with them (orders.payment_account_id).
 */
class TenantPaymentAccount extends Model
{
    use BelongsToTenant;

    protected $fillable = ['provider', 'merchant_id', 'api_key', 'secret_key', 'verified_at', 'removed_at'];

    protected $hidden = ['api_key', 'secret_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'verified_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    /** The current tenant's account that takes new orders, if any. */
    public static function active(): ?self
    {
        return self::query()->whereNotNull('verified_at')->whereNull('removed_at')->first();
    }
}
