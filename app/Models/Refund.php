<?php

namespace App\Models;

use App\Accounting\RecordOrderEntries;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A (partial) refund of an order; commission_minor is the platform commission given back with it. */
class Refund extends Model
{
    use BelongsToTenant;

    protected $fillable = ['order_id', 'amount_minor', 'commission_minor', 'reason', 'provider_reference'];

    protected static function booted(): void
    {
        // Every refund path (cancel, Kazançlar, lost slot) takes its share back out of the books (Faz 6).
        static::created(fn (Refund $refund) => app(RecordOrderEntries::class)->refunded($refund->order, $refund));
    }

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'commission_minor' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
