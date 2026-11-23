<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's session balance (spec §5): one paid package order, a package granted by hand, or one
 * month of a membership. Membership months have starts_at; no sessions_total means unlimited.
 */
class CustomerPackage extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['customer_id', 'offer_id', 'order_id', 'sessions_total', 'sessions_used', 'expires_at', 'granted_by', 'starts_at', 'renewal_stopped_at'];

    protected function casts(): array
    {
        return [
            'sessions_total' => 'integer',
            'sessions_used' => 'integer',
            'expires_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'renewal_stopped_at' => 'immutable_datetime',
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

    /** null = unlimited (a membership without a session count) */
    public function remaining(): ?int
    {
        return $this->sessions_total === null ? null : $this->sessions_total - $this->sessions_used;
    }

    public function isMembership(): bool
    {
        return $this->starts_at !== null;
    }

    /** Membership months running at $at. */
    public function scopeCurrentMemberships(Builder $query, CarbonImmutable $at): void
    {
        $query->whereNotNull('starts_at')->where('starts_at', '<=', $at)->where('expires_at', '>', $at);
    }

    /** Has sessions left, runs at $at (the appointment start) and covers the service; soonest to expire first. */
    public function scopeUsableFor(Builder $query, Offer $service, CarbonImmutable $at): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('sessions_total')->orWhereColumn('sessions_used', '<', 'sessions_total'))
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where('expires_at', '>', $at)
            ->whereIn('offer_id', fn ($sub) => $sub->select('package_id')->from('package_services')->where('service_id', $service->id))
            ->orderBy('expires_at');
    }
}
