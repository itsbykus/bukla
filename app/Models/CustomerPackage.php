<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's session balance from one paid package order (spec §5). */
class CustomerPackage extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['customer_id', 'offer_id', 'order_id', 'sessions_total', 'sessions_used', 'expires_at', 'granted_by'];

    protected function casts(): array
    {
        return [
            'sessions_total' => 'integer',
            'sessions_used' => 'integer',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function remaining(): int
    {
        return $this->sessions_total - $this->sessions_used;
    }

    /** Has sessions left, is still valid at $at (the appointment start) and covers the service; soonest to expire first. */
    public function scopeUsableFor(Builder $query, Offer $service, CarbonImmutable $at): void
    {
        $query->whereColumn('sessions_used', '<', 'sessions_total')
            ->where('expires_at', '>', $at)
            ->whereIn('offer_id', fn ($sub) => $sub->select('package_id')->from('package_services')->where('service_id', $service->id))
            ->orderBy('expires_at');
    }
}
