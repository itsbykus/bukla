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

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
