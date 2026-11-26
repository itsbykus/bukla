<?php

namespace App\Booking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Moves a customer's appointment to another offered time with the same staff member, under
 * the tenant's rules (spec §7): only before the cancellation deadline and at most
 * reschedule_max times. The order and the package session stay with the appointment.
 */
final class RescheduleAppointment
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function handle(Appointment $appointment, CarbonImmutable $newStartUtc, ?CarbonImmutable $now = null): Appointment
    {
        $now ??= CarbonImmutable::now();
        $newStartUtc = $newStartUtc->utc();

        try {
            return DB::transaction(function () use ($appointment, $newStartUtc, $now) {
                $appointment = Appointment::query()->with('offer', 'staffMember')->lockForUpdate()->findOrFail($appointment->id);
                if ($appointment->status !== AppointmentStatus::Confirmed) {
                    throw new CancellationNotAllowed('status');
                }
                if ($now->gt($appointment->cancellationDeadline())) {
                    throw new CancellationNotAllowed('too_late');
                }
                if ($appointment->reschedule_count >= $appointment->tenant->reschedule_max) {
                    throw new CancellationNotAllowed('reschedule_limit');
                }
                // The same time is no move: it would only use up one of the customer's reschedules.
                if ($newStartUtc->equalTo($appointment->starts_at)
                    || ! $this->availability->isOffered($appointment->offer, $newStartUtc, $appointment->staffMember, $now, ignoreAppointmentId: $appointment->id)) {
                    throw new SlotNotOffered(SlotNotOffered::TIME);
                }

                $endsAt = $newStartUtc->addMinutes($appointment->offer->duration_minutes);
                $appointment->update([
                    'starts_at' => $newStartUtc,
                    'ends_at' => $endsAt,
                    'blocked_until' => $endsAt->addMinutes($appointment->offer->buffer_minutes),
                    'reschedule_count' => $appointment->reschedule_count + 1,
                ]);

                return $appointment;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'appointments_no_overlap')) {
                throw new SlotTaken('This time was just booked.', previous: $e);
            }

            throw $e;
        }
    }
}
