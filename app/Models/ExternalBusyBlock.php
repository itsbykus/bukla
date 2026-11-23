<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A busy interval read from a staff member's Google Calendar; replaced on every sync (spec §8). */
class ExternalBusyBlock extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['staff_member_id', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
