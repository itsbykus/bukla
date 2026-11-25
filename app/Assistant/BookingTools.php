<?php

namespace App\Assistant;

use App\Booking\AvailabilityService;
use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\PaymentMode;
use App\Models\AiConversation;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Panel\PanelNotifier;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * What the booking assistant may do (Faz 10). Every tool works inside the tenant and only for the phone
 * that wrote: the model never sees another customer, notes or payments. Bookings are made only for
 * pay-at-venue services; paid ones get the page link. Results are short JSON for the model.
 */
final class BookingTools
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BookAppointment $book,
    ) {}

    /** @return list<array{name: string, description: string, schema: array<string, mixed>}> */
    public static function definitions(): array
    {
        $object = fn (array $properties) => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
        $date = ['type' => 'string', 'description' => 'Day in YYYY-MM-DD, in the business\'s time zone.'];
        $staff = ['type' => ['integer', 'null'], 'description' => 'Staff member id, or null for anyone.'];

        return [
            ['name' => 'find_free_times', 'description' => 'Free start times for one service on one day. Use before suggesting or booking a time.',
                'schema' => $object(['service_id' => ['type' => 'integer'], 'date' => $date, 'staff_id' => $staff])],
            ['name' => 'book_appointment', 'description' => 'Books a pay-at-venue service for the customer who is writing. Only after the customer clearly confirmed the service, day, time and name.',
                'schema' => $object([
                    'service_id' => ['type' => 'integer'], 'date' => $date, 'time' => ['type' => 'string', 'description' => 'HH:MM, 24-hour.'],
                    'staff_id' => $staff, 'name' => ['type' => 'string', 'description' => 'The customer\'s full name.'],
                    'location' => ['type' => 'string', 'enum' => ['in_person', 'online']],
                ])],
            ['name' => 'my_appointments', 'description' => 'Upcoming appointments of the customer who is writing.', 'schema' => $object([])],
            ['name' => 'hand_off', 'description' => 'Hands the conversation to the business owner when you cannot help (cancelling, rescheduling, complaints, questions you cannot answer from the facts given).',
                'schema' => $object(['summary' => ['type' => 'string', 'description' => 'One sentence for the owner: what the customer wants.']])],
        ];
    }

    /** @return array{content: string, isError: bool} */
    public function run(string $name, array $input, AiConversation $conversation, Tenant $tenant): array
    {
        try {
            return match ($name) {
                'find_free_times' => $this->freeTimes($input, $tenant),
                'book_appointment' => $this->bookAppointment($input, $conversation, $tenant),
                'my_appointments' => $this->myAppointments($conversation, $tenant),
                'hand_off' => $this->handOff($input, $conversation),
                default => self::error('unknown_tool'),
            };
        } catch (SlotTaken|SlotNotOffered) {
            return self::error('not_available: that time is not free (taken, outside working hours or too soon); check find_free_times and offer another');
        } catch (Throwable $e) {
            report($e);

            return self::error('failed');
        }
    }

    /** @return array{content: string, isError: bool} */
    private function freeTimes(array $input, Tenant $tenant): array
    {
        [$offer, $staff, $day] = $this->resolve($input, $tenant);
        if ($offer === null || $day === null) {
            return self::error('unknown_service_or_date');
        }
        if (isset($input['staff_id']) && $staff === null) {
            return self::error('unknown_staff: no such staff member for this service; ask the customer or use null for anyone');
        }
        $times = collect($this->availability->slots($offer, $day, $staff))
            ->map(fn ($slot) => $slot->start->setTimezone($tenant->timezone)->format('H:i'))
            ->unique()->take(config('assistant.max_times'))->values()->all();

        return self::ok(['date' => $day->format('Y-m-d'), 'times' => $times]);
    }

    /** @return array{content: string, isError: bool} */
    private function bookAppointment(array $input, AiConversation $conversation, Tenant $tenant): array
    {
        [$offer, $staff, $day] = $this->resolve($input, $tenant);
        if ($offer === null || $day === null || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($input['time'] ?? ''))) {
            return self::error('unknown_service_date_or_time');
        }
        if (isset($input['staff_id']) && $staff === null) {
            return self::error('unknown_staff: no such staff member for this service; ask the customer or use null for anyone');
        }
        if ($offer->payment_mode !== PaymentMode::Unpaid) {
            return self::error('payment_required: this service is paid online; send the customer the booking page '.$tenant->publicUrl());
        }
        $open = Appointment::query()->whereIn('status', AppointmentStatus::active())->where('starts_at', '>', now())
            ->whereHas('customer', fn ($q) => $q->where('phone', $conversation->phone))->count();
        if ($open >= $tenant->booking_max_open_per_phone) {
            return self::error("phone_limit: this number already has {$open} upcoming bookings; the business must be contacted");
        }
        $name = trim(mb_substr((string) ($input['name'] ?? ''), 0, 100));
        if ($name === '') {
            return self::error('name_required');
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $day->format('Y-m-d').' '.$input['time'], $tenant->timezone);
        $appointment = $this->book->handle($offer, $staff, $start->utc(),
            new CustomerData($name, $conversation->phone, verified: true), LocationMode::from($input['location'] ?? 'in_person'), collectPayment: false);

        $local = $start->locale($tenant->locale);

        return self::ok([
            'booked' => true, 'service' => $offer->name, 'when' => $local->localFormat('day').' '.$local->localFormat('time'),
            'with' => $appointment->staffMember?->name, 'manage_link' => $appointment->customer->myBookingsUrl($tenant),
        ]);
    }

    /** @return array{content: string, isError: bool} */
    private function myAppointments(AiConversation $conversation, Tenant $tenant): array
    {
        $customer = Customer::query()->where('phone', $conversation->phone)->first();
        $upcoming = $customer === null ? [] : Appointment::query()->with('offer')->where('customer_id', $customer->id)
            ->whereIn('status', AppointmentStatus::active())->where('starts_at', '>', now())->orderBy('starts_at')->limit(10)->get()
            ->map(function (Appointment $a) use ($tenant) {
                $at = $a->starts_at->setTimezone($tenant->timezone)->locale($tenant->locale);

                return ['service' => $a->offer->name, 'when' => $at->localFormat('day').' '.$at->localFormat('time')];
            })->all();

        return self::ok(['appointments' => $upcoming, 'manage_link' => $customer?->myBookingsUrl($tenant)]);
    }

    /** @return array{content: string, isError: bool} */
    private function handOff(array $input, AiConversation $conversation): array
    {
        $conversation->update(['paused_until' => now()->addHours((int) config('assistant.pause_hours'))]);
        PanelNotifier::customerWrote($conversation, mb_substr((string) ($input['summary'] ?? ''), 0, 300));

        return self::ok(['handed_off' => true, 'note' => 'Tell the customer the business will reply soon.']);
    }

    /** @return array{0: ?Offer, 1: ?StaffMember, 2: ?CarbonImmutable} */
    private function resolve(array $input, Tenant $tenant): array
    {
        $offer = Offer::query()->where('is_active', true)->find((int) ($input['service_id'] ?? 0));
        $offer = $offer?->isBookableService() ? $offer : null;
        $staff = isset($input['staff_id']) && $offer ? $offer->staffMembers()->where('is_active', true)->find((int) $input['staff_id']) : null;
        $date = (string) ($input['date'] ?? '');
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::createFromFormat('Y-m-d', $date, $tenant->timezone)?->startOfDay() : null;

        return [$offer, $staff, $day ?: null];
    }

    /** @return array{content: string, isError: bool} */
    private static function ok(array $data): array
    {
        return ['content' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'isError' => false];
    }

    /** @return array{content: string, isError: bool} */
    private static function error(string $message): array
    {
        return ['content' => $message, 'isError' => true];
    }
}
