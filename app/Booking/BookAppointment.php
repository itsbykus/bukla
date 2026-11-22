<?php

namespace App\Booking;

use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\PaymentMode;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Tenancy\CurrentTenant;
use App\Tenancy\MissingTenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Creates a confirmed, unpaid appointment for an offered slot (Faz 2: no payments yet).
 * Re-reads the offer, so a model that went stale after the page loaded is re-checked.
 */
final class BookAppointment
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly StaffAssigner $assigner,
    ) {}

    public function handle(
        Offer $offer,
        ?StaffMember $staff,
        CarbonImmutable $startUtc,
        CustomerData $customer,
        LocationMode $location,
        ?CarbonImmutable $now = null,
        ?int $minNoticeMinutes = null,
    ): Appointment {
        app(CurrentTenant::class)->id() ?? throw MissingTenantContext::forModel(Appointment::class);

        $offer = Offer::query()->find($offer->getKey());
        if ($offer === null || ! $offer->isBookableService() || $offer->payment_mode !== PaymentMode::Unpaid) {
            throw new SlotNotOffered(SlotNotOffered::OFFER);
        }
        if (! $offer->location_mode?->allows($location)) {
            throw new SlotNotOffered(SlotNotOffered::LOCATION);
        }

        $startUtc = $startUtc->utc();
        $staff = $this->resolveStaff($offer, $staff, $startUtc, $now, $minNoticeMinutes);

        try {
            return DB::transaction(function () use ($offer, $staff, $startUtc, $customer, $location) {
                // Phone is not verified yet: never rewrite an existing customer's identity,
                // only fill what is missing. The typed name is kept on the appointment.
                // firstOrCreate retries the look-up inside a savepoint if a parallel first booking
                // from the same phone inserted the customer first.
                $record = Customer::query()->firstOrCreate(
                    ['phone' => $customer->phone],
                    ['name' => $customer->name, 'email' => $customer->email],
                );
                $record->name ??= $customer->name;
                $record->email ??= $customer->email;
                if ($record->isDirty()) {
                    $record->save();
                }

                $endsAt = $startUtc->addMinutes($offer->duration_minutes);

                return Appointment::create([
                    'staff_member_id' => $staff->id,
                    'offer_id' => $offer->id,
                    'customer_id' => $record->id,
                    'booked_name' => $customer->name,
                    'starts_at' => $startUtc,
                    'ends_at' => $endsAt,
                    'blocked_until' => $endsAt->addMinutes($offer->buffer_minutes),
                    'status' => AppointmentStatus::Confirmed,
                    'location' => $location,
                    'price_minor' => $offer->price_minor,
                    'currency' => $offer->currency,
                ]);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'appointments_no_overlap')) {
                throw new SlotTaken('This time was just booked.', previous: $e);
            }

            throw $e;
        }
    }

    private function resolveStaff(Offer $offer, ?StaffMember $staff, CarbonImmutable $startUtc, ?CarbonImmutable $now, ?int $minNoticeMinutes): StaffMember
    {
        if ($staff !== null) {
            if (! $this->availability->isOffered($offer, $startUtc, $staff, $now, $minNoticeMinutes)) {
                throw new SlotNotOffered(SlotNotOffered::TIME);
            }

            return $staff;
        }

        $localDate = $startUtc->setTimezone($offer->tenant->timezone)->startOfDay();
        foreach ($this->availability->slots($offer, $localDate, null, $now, $minNoticeMinutes) as $slot) {
            if ($slot->start->equalTo($startUtc)) {
                return $this->assigner->pick($slot->staffIds, $localDate);
            }
        }

        throw new SlotNotOffered(SlotNotOffered::TIME);
    }
}
