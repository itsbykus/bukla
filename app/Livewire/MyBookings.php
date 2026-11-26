<?php

namespace App\Livewire;

use App\Booking\AvailabilityService;
use App\Booking\CancelAppointment;
use App\Booking\CancellationNotAllowed;
use App\Booking\RescheduleAppointment;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Customers\PhoneVerification;
use App\Customers\Privacy\ExportCustomerData;
use App\Enums\AppointmentStatus;
use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Livewire\Concerns\VerifiesPhone;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\DataRequest;
use App\Models\Order;
use App\Models\Tenant;
use App\Panel\PanelNotifier;
use App\Payments\PaymentProviderError;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Randevularım" (spec §7 step 7): no account. The customer proves their phone with a code
 * (or this device remembers it) and sees only that phone's records in this tenant: upcoming
 * appointments with cancel/reschedule under the tenant's rules, packages, bought files.
 * A signed link only fills in the phone; it never opens the page by itself.
 */
class MyBookings extends Component
{
    use VerifiesPhone;

    public const DAYS_SHOWN = 14;

    #[Locked]
    public string $tenantId;

    /** The typed phone, or the proven one once verified. Never a link's phone before the code. */
    public string $phone = '';

    /** A signed link's phone, encrypted: the page state must not reveal it to whoever holds the link. */
    #[Locked]
    public ?string $linkedPhone = null;

    /** phone → verify → list */
    public string $step = 'phone';

    public ?string $error = null;

    public ?string $notice = null;

    /** The appointment whose new time is being picked, and the day shown. */
    public ?int $rescheduleId = null;

    public ?string $rescheduleDate = null;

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

    public function mount(string $tenantId, ?string $prefillPhone = null): void
    {
        $this->tenantId = $tenantId;
        $this->boot();

        $verification = app(PhoneVerification::class);
        $phone = $prefillPhone ?? $verification->lastRemembered();
        if ($phone !== null && $verification->isVerified($phone)) {
            $this->phone = $phone; // this device already proved it
            $this->step = 'list';
        } elseif ($prefillPhone !== null) {
            $this->linkedPhone = Crypt::encryptString($prefillPhone);
        }
    }

    public function requestCode(PhoneVerification $verification): void
    {
        if ($this->linkedPhone === null) {
            $this->validate(['phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                if (PhoneNumber::normalize((string) $value) === null) {
                    $fail(__('booking.errors.phone'));
                }
            }]], ['phone.*' => __('booking.errors.phone')]);
        }

        if ($this->phoneVerified()) {
            $this->step = 'list';

            return;
        }
        // The same answer whether or not this phone has anything here.
        if ($this->sendCode($verification)) {
            $this->step = 'verify';
        }
    }

    public function verify(PhoneVerification $verification): void
    {
        if ($this->step === 'verify' && $this->confirmCode($verification)) {
            $this->phone = $this->verificationPhone(); // proven: safe to keep from now on
            $this->linkedPhone = null;
            $this->step = 'list';
        }
    }

    protected function verificationPhone(): string
    {
        return $this->phone === '' && $this->linkedPhone !== null ? Crypt::decryptString($this->linkedPhone) : $this->phone;
    }

    public function changePhone(): void
    {
        $this->reset(['code', 'codeSentAt', 'error', 'notice', 'rescheduleId', 'rescheduleDate', 'linkedPhone']);
        $this->phone = '';
        $this->step = 'phone';
    }

    public function cancel(int $appointmentId, CancelAppointment $cancel): void
    {
        $appointment = $this->ownAppointment($appointmentId);
        $this->reset(['error', 'notice']);

        try {
            $outcome = $cancel->handle($appointment, 'customer', (string) request()->ip());
        } catch (PaymentProviderError) {
            $this->error = __('my_bookings.errors.refund_failed');

            return;
        } catch (CancellationNotAllowed) {
            $this->error = __('my_bookings.errors.cannot_cancel');

            return;
        }

        $this->notice = match (true) {
            $outcome->refunded !== null => __('my_bookings.cancelled_refunded', ['amount' => $outcome->refunded->format(app()->getLocale())]),
            $outcome->sessionReturned => __('my_bookings.cancelled_session_back'),
            $outcome->late => __('my_bookings.cancelled_late'),
            default => __('my_bookings.cancelled'),
        };
    }

    public function startReschedule(int $appointmentId): void
    {
        $appointment = $this->ownAppointment($appointmentId);
        $this->reset(['error', 'notice']);
        $this->rescheduleId = $appointment->id;
        $this->rescheduleDate = collect($this->rescheduleDates($appointment))->firstWhere('available', true)['date'] ?? null;
    }

    public function reschedule(int $appointmentId, string $date, string $time, RescheduleAppointment $reschedule): void
    {
        $appointment = $this->ownAppointment($appointmentId);
        $this->reset(['error', 'notice']);
        if (self::localDate("{$date} {$time}", 'Y-m-d H:i', $this->tenant->timezone) === null) {
            $this->error = __('my_bookings.errors.taken');

            return;
        }

        try {
            $reschedule->handle($appointment, self::localDate("{$date} {$time}", 'Y-m-d H:i', $this->tenant->timezone));
        } catch (CancellationNotAllowed $e) {
            $this->error = __("my_bookings.errors.{$e->reason}");

            return;
        } catch (SlotNotOffered|SlotTaken) {
            $this->error = __('my_bookings.errors.taken');

            return;
        }

        $this->reset(['rescheduleId', 'rescheduleDate']);
        $this->notice = __('my_bookings.moved');
    }

    /** Only the verified phone's own appointment in this tenant; anything else is a 404. */
    /** A membership month of this customer: stop the renewal link (the month itself stays usable). */
    public function stopRenewal(int $packageId): void
    {
        abort_unless($this->step === 'list' && $this->phoneVerified(), 403);
        CustomerPackage::query()->whereIn('customer_id', $this->customerIds())->whereNotNull('starts_at')->findOrFail($packageId)
            ->update(['renewal_stopped_at' => now()]);
    }

    /** KVKK access right (spec §14): this tenant's records for the proven phone, as a JSON file. */
    public function downloadData(ExportCustomerData $export): ?StreamedResponse
    {
        $customer = $this->privacyCustomer();
        if ($customer === null) {
            return null;
        }
        $json = json_encode($export->handle($customer), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(fn () => print ($json), "verilerim-{$this->tenant->slug}.json", ['Content-Type' => 'application/json']);
    }

    /** KVKK erasure (spec §14): a request the tenant, as data controller, answers. One open request per customer. */
    public function requestErasure(): void
    {
        $customer = $this->privacyCustomer();
        if ($customer === null || $customer->dataRequests()->where('status', 'open')->exists()) {
            return;
        }

        try {
            $request = DataRequest::create(['customer_id' => $customer->id, 'type' => 'erase', 'requested_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return; // a parallel click asked first
        }
        PanelNotifier::dataRequested($request);
    }

    /** The proven phone's customer here, counted against the hourly limit; null (with the reason shown) when over it. */
    private function privacyCustomer(): ?Customer
    {
        abort_unless($this->step === 'list' && $this->phoneVerified(), 403);
        $this->reset(['error', 'notice']);
        $key = "kvkk:{$this->tenantId}:".PhoneNumber::normalize($this->phone);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = __('kvkk.throttled');

            return null;
        }
        RateLimiter::hit($key, 3600);

        return Customer::query()->whereIn('id', $this->customerIds())->first();
    }

    /** A date typed (or sent) by the browser, in the tenant's zone; null unless it is a real date in exactly that format. */
    private static function localDate(string $value, string $format, string $tz): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat("!{$format}", $value, $tz);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date !== null && $date->format($format) === $value ? $date : null;
    }

    private function ownAppointment(int $id): Appointment
    {
        abort_unless($this->step === 'list' && $this->phoneVerified(), 403);

        return Appointment::query()->whereIn('customer_id', $this->customerIds())->findOrFail($id);
    }

    /** @return Collection<int, int> */
    private function customerIds(): Collection
    {
        return Customer::query()->where('phone', PhoneNumber::normalize($this->phone))->pluck('id');
    }

    public function render(): View
    {
        $data = ['upcoming' => collect(), 'past' => collect(), 'packages' => collect(), 'memberships' => collect(), 'files' => collect(), 'rescheduling' => null,
            'customer' => null, 'erasureRequested' => false, 'businessName' => $this->tenant->name];

        if ($this->step === 'list' && $this->phoneVerified()) {
            $ids = $this->customerIds();
            $mine = fn () => Appointment::query()->with('offer', 'staffMember', 'order', 'customerPackage')->whereIn('customer_id', $ids);

            $data['upcoming'] = $mine()->where('status', AppointmentStatus::Confirmed)->where('starts_at', '>', now())->orderBy('starts_at')->get();
            $data['past'] = $mine()->where(fn (Builder $q) => $q->where('starts_at', '<=', now())->orWhere('status', AppointmentStatus::Cancelled))
                ->orderByDesc('starts_at')->limit(10)->get();
            $data['packages'] = CustomerPackage::query()->with('offer')->whereIn('customer_id', $ids)->whereNull('starts_at')
                ->where('expires_at', '>', now())->orderBy('expires_at')->get();
            $data['memberships'] = CustomerPackage::query()->with('offer')->whereIn('customer_id', $ids)
                ->currentMemberships(CarbonImmutable::now())->orderBy('expires_at')->get();
            $data['files'] = Order::query()->with('offer')->whereIn('customer_id', $ids)
                ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
                ->whereHas('offer', fn (Builder $q) => $q->where('type', OfferType::Digital))->latest('paid_at')->get();
            $data['rescheduling'] = $this->rescheduleId ? $data['upcoming']->firstWhere('id', $this->rescheduleId) : null;
            $data['customer'] = Customer::query()->whereIn('id', $ids)->first();
            $data['erasureRequested'] = $data['customer']?->dataRequests()->where('status', 'open')->exists() ?? false;
        }

        return view('livewire.my-bookings', $data + [
            'tz' => $this->tenant->timezone,
            'dates' => $data['rescheduling'] ? $this->rescheduleDates($data['rescheduling']) : [],
            'times' => $data['rescheduling'] && self::localDate((string) $this->rescheduleDate, 'Y-m-d', $this->tenant->timezone) ? $this->rescheduleTimes($data['rescheduling']) : [],
        ]);
    }

    /** What cancelling would do, said before the customer confirms. */
    public function cancelPreview(Appointment $appointment): string
    {
        $order = $appointment->order;
        $paid = $order && in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true);
        if (now()->gt($appointment->cancellationDeadline())) {
            return match (true) {
                $paid => __('my_bookings.preview.late_paid'),
                $appointment->customer_package_id !== null => __('my_bookings.preview.late_session'),
                default => __('my_bookings.preview.free'),
            };
        }
        if ($paid) {
            return __('my_bookings.preview.refund', ['amount' => Money::of($order->amount_minor - $order->refunded_minor, $order->currency)->format(app()->getLocale())]);
        }

        return $appointment->customer_package_id ? __('my_bookings.preview.session') : __('my_bookings.preview.free');
    }

    public function canReschedule(Appointment $appointment): bool
    {
        return $appointment->reschedule_count < $this->tenant->reschedule_max && now()->lte($appointment->cancellationDeadline());
    }

    /** @return list<array{date: string, label: string, available: bool}> */
    private function rescheduleDates(Appointment $appointment): array
    {
        $today = CarbonImmutable::now($this->tenant->timezone)->startOfDay()->locale(app()->getLocale());

        return collect(range(0, self::DAYS_SHOWN - 1))->map(function (int $i) use ($today, $appointment) {
            $day = $today->addDays($i);

            return [
                'date' => $day->format('Y-m-d'),
                'label' => $day->translatedFormat('D j'),
                'available' => app(AvailabilityService::class)->slots($appointment->offer, $day, $appointment->staffMember, ignoreAppointmentId: $appointment->id) !== [],
            ];
        })->all();
    }

    /** @return list<array{time: string, full: bool}> */
    private function rescheduleTimes(Appointment $appointment): array
    {
        $tz = $this->tenant->timezone;

        return array_values(array_map(
            fn ($slot) => ['time' => $slot->start->setTimezone($tz)->format('H:i'), 'full' => false],
            array_filter( // its own time is not a move
                app(AvailabilityService::class)->slots($appointment->offer, CarbonImmutable::parse($this->rescheduleDate, $tz), $appointment->staffMember, ignoreAppointmentId: $appointment->id),
                fn ($slot) => ! $slot->start->equalTo($appointment->starts_at),
            ),
        ));
    }
}
