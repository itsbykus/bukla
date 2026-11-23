<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's Google Calendar (spec §8). status: connected | disconnected (Google refused the token). */
class GoogleConnection extends Model
{
    use BelongsToTenant;

    protected $fillable = ['staff_member_id', 'google_email', 'refresh_token', 'status', 'last_error', 'last_synced_at'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'last_synced_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        // Gone from our side: stale busy times must not keep slots closed, and old events are no longer ours to move.
        static::deleted(function (GoogleConnection $connection) {
            ExternalBusyBlock::query()->where('staff_member_id', $connection->staff_member_id)->delete();
            Appointment::query()->where('staff_member_id', $connection->staff_member_id)->whereNotNull('google_event_id')
                ->update(['google_event_id' => null]);
        });
    }

    /** Google refused the token (access withdrawn): disconnected, and its busy times dropped. */
    public function markRevoked(): void
    {
        $this->update(['status' => 'disconnected', 'last_error' => 'revoked']);
        ExternalBusyBlock::query()->where('staff_member_id', $this->staff_member_id)->delete();
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
