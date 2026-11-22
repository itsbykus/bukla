<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One working range of a staff member on an ISO weekday (1 = Monday). Local wall-clock times. */
class WorkingHour extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['staff_member_id', 'weekday', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
