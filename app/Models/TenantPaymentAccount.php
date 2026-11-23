<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A Profesyonel tenant's own iyzico account (spec §10): no marketplace split, no commission.
 * Removing it keeps the row (removed_at): orders opened with these keys are refunded with them.
 */
class TenantPaymentAccount extends Model
{
    use BelongsToTenant;

    protected $fillable = ['provider', 'api_key', 'secret_key', 'verified_at', 'removed_at'];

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
