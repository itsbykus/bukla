<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Messaging\AppointmentObserver;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Times are UTC; blocked_until = ends_at + buffer (what the overlap constraint uses). */
#[ObservedBy([AppointmentObserver::class])]
class Appointment extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'staff_member_id', 'offer_id', 'customer_id', 'booked_name', 'starts_at', 'ends_at', 'blocked_until',
        'status', 'location', 'price_minor', 'currency', 'notes', 'hold_expires_at', 'cancellation_reason',
        'customer_package_id', 'reschedule_count',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'blocked_until' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'location' => LocationMode::class,
            'price_minor' => 'integer',
        ];
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /** Until when the customer may cancel for free or move the appointment (tenant's cancel_notice_hours). */
    public function cancellationDeadline(): CarbonImmutable
    {
        return $this->starts_at->subHours($this->tenant->cancel_notice_hours);
    }

    /** The package balance a session was taken from (Faz 4), if any. */
    public function customerPackage(): BelongsTo
    {
        return $this->belongsTo(CustomerPackage::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The online meeting: the Meet link Google opened for it, else the esnaf's fixed link; none for in-person. */
    public function meetingUrl(): ?string
    {
        if ($this->location !== LocationMode::Online) {
            return null;
        }

        return $this->meeting_url ?? TenantProfile::query()->value('meeting_url');
    }
}
