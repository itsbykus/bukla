<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's erasure request (spec §14). The tenant answers it within config('legal.request_days'). */
class DataRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'type', 'status', 'reject_reason', 'requested_at', 'resolved_at', 'resolved_by'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function dueAt(): CarbonImmutable
    {
        return $this->requested_at->addDays((int) config('legal.request_days'));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->dueAt()->isPast();
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->where('status', 'open')->where('requested_at', '<', now()->subDays((int) config('legal.request_days')));
    }
}
