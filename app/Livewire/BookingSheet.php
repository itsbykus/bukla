<?php

namespace App\Livewire;

use App\Booking\AvailabilityService;
use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Models\Appointment;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Support\PhoneNumber;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Public booking sheet (spec §7, Faz 2: unpaid services). Placed once on the tenant page and
 * opened with $dispatch('open-booking', { offerId }). Livewire update requests do not pass the
 * page middleware, so the tenant context is re-established from the locked tenantId on every request.
 */
class BookingSheet extends Component
{
    public const DAYS_SHOWN = 14;

    /** Booking attempts per visitor (IP) and tenant per hour. */
    public const MAX_ATTEMPTS_PER_HOUR = 5;

    /** Upcoming active appointments one phone may hold at a tenant. */
    public const MAX_OPEN_PER_PHONE = 3;

    #[Locked]
    public string $tenantId;

    public bool $open = false;

    public ?int $offerId = null;

    public ?string $date = null;

    public ?int $staffId = null;

    public ?string $time = null;

    public string $location = 'in_person';

    public string $name = '';

    public string $phone = '';

    /** pick → details → done */
    public string $step = 'pick';

    public ?string $error = null;

    /** @var array<string, string>|null */
    public ?array $summary = null;

    private ?Tenant $tenant = null;

    public function boot(): void
    {
        Rls::setBypass(false);
        $this->tenant = isset($this->tenantId)
            ? Tenant::query()->whereKey($this->tenantId)->where('status', 'active')->first()
            : null;
        abort_if($this->tenant === null && isset($this->tenantId), 404);

        if ($this->tenant) {
            app(CurrentTenant::class)->set($this->tenant);
        }
    }

    public function mount(string $tenantId): void
    {
        $this->tenantId = $tenantId;
        $this->boot();
    }

    #[On('open-booking')]
    public function openFor(int $offerId): void
    {
        $this->reset(['offerId', 'date', 'staffId', 'time', 'name', 'phone', 'error', 'summary']);
        $this->step = 'pick';
        $this->open = true;

        $offer = Offer::query()->active()->find($offerId);
        if ($offer === null || ! $offer->isBookableService()) {
            $this->error = __('booking.errors.unavailable');

            return;
        }

        $this->offerId = $offer->id;
        $this->location = $offer->location_mode === LocationMode::Online ? 'online' : 'in_person';
        $this->date = collect($this->dates())->firstWhere('available', true)['date'] ?? null;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function updatedDate(): void
    {
        $this->time = null;
    }

    public function updatedStaffId(): void
    {
        $this->time = null;
    }

    public function next(): void
    {
        $this->validate(['time' => ['required', 'date_format:H:i']], ['time.required' => __('booking.errors.pick_time')]);
        $this->step = 'details';
    }

    public function back(): void
    {
        $this->step = 'pick';
    }

    public function book(BookAppointment $booking): void
    {
        $this->validate(
            [
                'name' => ['required', 'string', 'min:2', 'max:80'],
                'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                    if (PhoneNumber::normalize((string) $value) === null) {
                        $fail(__('booking.errors.phone'));
                    }
                }],
            ],
            ['name.*' => __('booking.errors.name'), 'phone.*' => __('booking.errors.phone')],
        );
        $phone = PhoneNumber::normalize($this->phone);

        $throttle = "booking:{$this->tenant->id}:".request()->ip();
        if (RateLimiter::tooManyAttempts($throttle, self::MAX_ATTEMPTS_PER_HOUR)) {
            $this->error = __('booking.errors.too_many');

            return;
        }
        RateLimiter::hit($throttle, 3600);

        $openForPhone = Appointment::query()
            ->whereIn('status', AppointmentStatus::active())
            ->where('starts_at', '>', now())
            ->whereHas('customer', fn ($query) => $query->where('phone', $phone))
            ->count();
        if ($openForPhone >= self::MAX_OPEN_PER_PHONE) {
            $this->error = __('booking.errors.phone_limit', ['max' => self::MAX_OPEN_PER_PHONE]);

            return;
        }

        $offer = $this->offer();
        // A chosen staff member who is gone must not silently become "anyone".
        $staff = $this->staffId ? $this->chosenStaff() : null;
        if ($offer === null || ($this->staffId && $staff === null)) {
            $this->staffId = null;
            $this->failBack(__('booking.errors.unavailable'));

            return;
        }

        try {
            $appointment = $booking->handle(
                $offer,
                $staff,
                CarbonImmutable::parse("{$this->date} {$this->time}", $this->tenant->timezone)->utc(),
                new CustomerData(trim($this->name), $phone),
                LocationMode::from($this->location),
            );
        } catch (SlotTaken) {
            $this->failBack(__('booking.errors.taken'));

            return;
        } catch (SlotNotOffered $e) {
            $this->failBack($e->reason === SlotNotOffered::OFFER ? __('booking.errors.unavailable') : __('booking.errors.taken'));

            return;
        }

        $local = $appointment->starts_at->setTimezone($this->tenant->timezone)->locale(app()->getLocale());
        $this->summary = [
            'offer' => $offer->name,
            'when' => $local->translatedFormat('j F l').', '.$local->format('H.i'),
            'staff' => $appointment->staffMember->name,
            'where' => $appointment->location === LocationMode::Online ? __('public.locations.online') : (string) ($this->tenant->profile?->address ?? ''),
        ];
        $this->step = 'done';
        $this->error = null;
    }

    public function render(): View
    {
        $offer = $this->offer();

        return view('livewire.booking-sheet', [
            'offer' => $offer,
            'staffOptions' => $offer ? $offer->staffMembers()->where('staff_members.is_active', true)->orderBy('sort')->get(['staff_members.id', 'staff_members.name']) : collect(),
            'dates' => $offer ? $this->dates() : [],
            'times' => $offer && $this->date ? $this->slots($offer) : [],
            'allowsBoth' => $offer?->location_mode === LocationMode::Both,
        ]);
    }

    private function failBack(string $message): void
    {
        $this->error = $message;
        $this->time = null;
        $this->step = 'pick';
    }

    private function chosenStaff(): ?StaffMember
    {
        return StaffMember::query()->where('is_active', true)->find($this->staffId);
    }

    private function offer(): ?Offer
    {
        return $this->offerId ? Offer::query()->active()->find($this->offerId) : null;
    }

    /** @return list<array{date: string, label: string, available: bool}> */
    private function dates(): array
    {
        $offer = $this->offer();
        $today = CarbonImmutable::now($this->tenant->timezone)->startOfDay()->locale(app()->getLocale());
        $staff = $this->staffId ? $this->chosenStaff() : null;

        return collect(range(0, self::DAYS_SHOWN - 1))->map(function (int $i) use ($today, $offer, $staff) {
            $day = $today->addDays($i);

            return [
                'date' => $day->format('Y-m-d'),
                'label' => $day->translatedFormat('D j'),
                'available' => $offer !== null && app(AvailabilityService::class)->slots($offer, $day, $staff) !== [],
            ];
        })->all();
    }

    /** @return list<array{time: string, full: bool}> */
    private function slots(Offer $offer): array
    {
        $tz = $this->tenant->timezone;
        $staff = $this->staffId ? $this->chosenStaff() : null;

        return array_map(
            fn ($slot) => ['time' => $slot->start->setTimezone($tz)->format('H:i'), 'full' => false],
            app(AvailabilityService::class)->slots($offer, CarbonImmutable::parse($this->date, $tz), $staff),
        );
    }
}
