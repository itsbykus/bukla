<?php

namespace App\Filament\Esnaf\Resources\Appointments\Pages;

use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Enums\LocationMode;
use App\Filament\Esnaf\Resources\Appointments\AppointmentResource;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Panel\Visibility;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    /** Goes through the same booking rules as the public page, without the minimum notice. */
    protected function handleRecordCreation(array $data): Model
    {
        $tz = Filament::getTenant()->timezone;
        if (! Visibility::isOwner() && ! in_array((int) ($data['staff_member_id'] ?? 0), Visibility::staffIds(), true)) {
            throw ValidationException::withMessages(['data.staff_member_id' => __('validation.in', ['attribute' => __('appointments.fields.staff')])]);
        }

        try {
            return app(BookAppointment::class)->handle(
                Offer::findOrFail($data['offer_id']),
                filled($data['staff_member_id'] ?? null) ? StaffMember::findOrFail($data['staff_member_id']) : null,
                CarbonImmutable::parse("{$data['date']} {$data['time']}", $tz)->utc(),
                new CustomerData($data['customer_name'], PhoneNumber::normalize($data['customer_phone'])),
                LocationMode::from($data['location']),
                minNoticeMinutes: 0,
                collectPayment: false, // taken by phone: paid at the shop
            );
        } catch (SlotTaken|SlotNotOffered $e) {
            $field = $e instanceof SlotNotOffered && $e->reason === SlotNotOffered::LOCATION ? 'data.location' : 'data.time';

            throw ValidationException::withMessages([$field => __('appointments.validation.time_taken')]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
