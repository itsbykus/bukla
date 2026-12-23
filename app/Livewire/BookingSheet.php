<?php

namespace App\Livewire;

use App\Booking\AvailabilityService;
use App\Booking\BookAppointment;
use App\Booking\CustomerData;
use App\Booking\SlotNotOffered;
use App\Booking\SlotTaken;
use App\Customers\PhoneVerification;
use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMode;
use App\Livewire\Concerns\VerifiesPhone;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Models\Order;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Payments\Checkout\ConsentDocuments;
use App\Payments\Checkout\StartCheckout;
use App\Payments\Data\CheckoutSession;
use App\Payments\PaymentProviderError;
use App\Payments\ReleaseExpiredHolds;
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
    use VerifiesPhone;

    public const DAYS_SHOWN = 14;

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

    public string $email = '';

    /**
     * Unpaid: pick → details → verify → done. Paid: pick → details → verify → consent → pay → (return) done.
     * verify is skipped when this device already proved the phone (Faz 4).
     */
    public string $step = 'pick';

    public bool $consent = false;

    /** Outcome shown after the payment form: paid, failed, expired, pending, refunded, slot_lost. */
    #[Locked]
    public ?string $result = null;

    #[Locked]
    public ?string $orderId = null;

    /** The privacy notice on the host the visitor came to; updates go to /livewire/update, which knows no host. */
    #[Locked]
    public ?string $kvkkUrl = null;

    /** The package balance offered at the use_package step (Faz 4). */
    #[Locked]
    public ?int $packageId = null;

    /** The provider's form markup, rendered unescaped: locked so the browser can never set it. */
    #[Locked]
    public ?string $checkoutHtml = null;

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

    public function mount(string $tenantId, ?string $orderId = null, ?string $kvkkUrl = null): void
    {
        $this->tenantId = $tenantId;
        $this->kvkkUrl = $kvkkUrl;
        $this->boot();

        $order = $orderId ? Order::query()->with('offer', 'appointment.offer', 'appointment.staffMember')->find($orderId) : null;
        if ($order !== null) {
            $this->showResult($order);
        }
    }

    /** Back from the payment form: open the sheet on the outcome (spec §7 step 6). */
    private function showResult(Order $order): void
    {
        $this->open = true;
        $this->offerId = $order->offer_id;
        $this->result = match ($order->status) {
            OrderStatus::Paid, OrderStatus::PartiallyRefunded => 'paid',
            OrderStatus::Refunded => $order->failure_reason === 'slot_lost' ? 'slot_lost' : 'refunded',
            OrderStatus::RefundPending => 'refund_pending',
            OrderStatus::Pending => 'pending',
            OrderStatus::Expired => 'expired',
            OrderStatus::Failed => 'failed',
        };

        if ($this->result === 'paid') {
            $order->appointment ? $this->showDone($order->appointment) : $this->showPurchaseDone($order);

            return;
        }

        $this->step = 'result';
    }

    #[On('open-booking')]
    public function openFor(int $offerId): void
    {
        $this->reset(['offerId', 'date', 'staffId', 'time', 'name', 'phone', 'email', 'code', 'codeSentAt', 'packageId', 'error', 'summary', 'consent', 'orderId', 'checkoutHtml', 'result']);
        $this->step = 'pick';
        $this->open = true;

        $offer = Offer::query()->active()->find($offerId);
        if ($offer !== null && $offer->type !== OfferType::Service && $offer->isPurchasable()) {
            // A package or a file: no time to pick (Faz 4).
            $this->offerId = $offer->id;
            $this->step = 'details';

            return;
        }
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

    /** The browser sets date, time and location: anything but a real value is dropped, so parsing never breaks. */
    public function updatedDate(): void
    {
        $this->time = null;
        $day = $this->date === null ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->date);
        if ($this->date !== null && ($day === false || $day->format('Y-m-d') !== $this->date)) {
            $this->date = null;
        }
    }

    public function updatedTime(): void
    {
        if ($this->time !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $this->time) !== 1) {
            $this->time = null;
        }
    }

    public function updatedLocation(): void
    {
        if (LocationMode::tryFrom($this->location) === null) {
            $this->location = LocationMode::InPerson->value;
        }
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

    public function book(BookAppointment $booking, PhoneVerification $verification): void
    {
        $this->validateDetails();

        if (! $this->phoneVerified()) {
            if ($this->sendCode($verification)) {
                $this->step = 'verify';
            }

            return;
        }

        $this->proceed($booking);
    }

    public function verify(BookAppointment $booking, PhoneVerification $verification): void
    {
        if ($this->step !== 'verify' || ! $this->confirmCode($verification)) {
            return;
        }

        $this->proceed($booking);
    }

    public function changePhone(): void
    {
        $this->reset(['code', 'codeSentAt', 'error']);
        $this->step = 'details';
    }

    /** Books with one session from the customer's package (Faz 4): nothing to pay. */
    public function usePackage(BookAppointment $booking): void
    {
        $offer = $this->offer();
        $balance = $offer && $this->step === 'use_package' ? $this->usablePackage($offer) : null;
        if ($balance === null) {
            $this->failBack(__('booking.errors.package_unavailable'));

            return;
        }

        $appointment = $this->attemptBooking($booking, $balance);
        if ($appointment !== null) {
            $this->showDone($appointment);
        }
    }

    public function skipPackage(BookAppointment $booking): void
    {
        if ($this->step === 'use_package') {
            $this->proceed($booking, offerPackage: false);
        }
    }

    /**
     * After the phone is proven: a usable package is offered first, then unpaid books now and
     * paid shows the texts first.
     */
    private function proceed(BookAppointment $booking, bool $offerPackage = true): void
    {
        $offer = $this->offer();
        $balance = $offerPackage && $offer?->type === OfferType::Service ? $this->usablePackage($offer) : null;
        if ($balance !== null) {
            $this->packageId = $balance->id;
            $this->error = null;
            $this->step = 'use_package';

            return;
        }

        if ($offer !== null && $offer->payment_mode !== PaymentMode::Unpaid) {
            // Paid: show the texts first; the time is held only once the customer chooses to pay.
            $this->consent = false;
            $this->error = null;
            $this->step = 'consent';

            return;
        }

        $appointment = $this->attemptBooking($booking);
        if ($appointment === null) {
            return;
        }

        $this->showDone($appointment);
    }

    public function pay(BookAppointment $booking, StartCheckout $start, ConsentDocuments $documents): void
    {
        // A public action: only from the consent step, only for a paid service, details re-checked.
        if ($this->step !== 'consent') {
            return;
        }
        $offer = $this->offer();
        if ($offer === null || $offer->payment_mode === PaymentMode::Unpaid) {
            $this->failBack(__('booking.errors.unavailable'));

            return;
        }
        $this->validateDetails();
        $this->validate(['consent' => ['accepted']], ['consent.accepted' => __('booking.errors.consent')]);

        try {
            $started = $offer->type === OfferType::Service
                ? $this->startBooking($booking, $start, $documents)
                : $this->startPurchase($offer, $start, $documents);
        } catch (PaymentProviderError) {
            $this->error = __('booking.errors.payment_unavailable');
            $this->step = 'consent';

            return;
        }
        if ($started === null) {
            return;
        }
        ['order' => $order, 'session' => $session] = $started;

        $this->orderId = $order->id;
        $this->checkoutHtml = $session->formHtml;
        $this->error = null;
        $this->step = 'pay';
    }

    /** @return array{order: Order, session: CheckoutSession}|null */
    private function startBooking(BookAppointment $booking, StartCheckout $start, ConsentDocuments $documents): ?array
    {
        $appointment = $this->attemptBooking($booking);
        if ($appointment === null) {
            return null;
        }

        $offer = $appointment->offer;
        $text = $documents->render($this->tenant, $offer, $appointment->starts_at, $offer->amountDueNow());

        return $start->handle($appointment, $text, (string) request()->ip());
    }

    /** A package or a file (Faz 4): same checks as a booking, minus the time. @return array{order: Order, session: CheckoutSession}|null */
    private function startPurchase(Offer $offer, StartCheckout $start, ConsentDocuments $documents): ?array
    {
        if (! $this->phoneVerified()) {
            $this->step = 'details';

            return null;
        }
        if (! $offer->isPurchasable()) {
            $this->failBack(__('booking.errors.unavailable'));

            return null;
        }
        if (! $this->withinLimits(countOpenBookings: false)) {
            $this->step = 'details';

            return null;
        }

        $customer = Customer::remember($this->customerData());
        $text = $documents->render($this->tenant, $offer, null, $offer->amountDueNow());

        return $start->forPurchase($offer, $customer, $text, (string) request()->ip());
    }

    public function cancelPayment(ReleaseExpiredHolds $holds): void
    {
        $order = $this->orderId ? Order::query()->with('appointment')->find($this->orderId) : null;
        if ($order?->appointment) {
            $holds->release($order->appointment);
        } elseif ($order?->status === OrderStatus::Pending) {
            $order->update(['status' => OrderStatus::Expired]);
        }

        $this->reset(['orderId', 'checkoutHtml', 'consent', 'time']);
        $this->step = $this->offer()?->type === OfferType::Service ? 'pick' : 'details';
    }

    private function validateDetails(): void
    {
        $this->validate(
            [
                'name' => ['required', 'string', 'min:2', 'max:80'],
                'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                    if (PhoneNumber::normalize((string) $value) === null) {
                        $fail(__('booking.errors.phone'));
                    }
                }],
                'email' => ['nullable', 'email:rfc', 'max:120'],
            ],
            ['name.*' => __('booking.errors.name'), 'phone.*' => __('booking.errors.phone'), 'email.*' => __('booking.errors.email')],
        );
    }

    /** The tenant's abuse limits: attempts per visitor per hour, open bookings per phone. */
    private function withinLimits(bool $countOpenBookings = true): bool
    {
        $throttle = "booking:{$this->tenant->id}:".request()->ip();
        if (RateLimiter::tooManyAttempts($throttle, $this->tenant->booking_attempts_per_hour)) {
            $this->error = __('booking.errors.too_many');

            return false;
        }
        RateLimiter::hit($throttle, 3600);
        if (! $countOpenBookings) {
            return true;
        }

        $phone = PhoneNumber::normalize($this->phone);
        $openForPhone = Appointment::query()
            ->whereIn('status', AppointmentStatus::active())
            ->where('starts_at', '>', now())
            ->whereHas('customer', fn ($query) => $query->where('phone', $phone))
            ->count();
        if ($openForPhone >= $this->tenant->booking_max_open_per_phone) {
            $this->error = __('booking.errors.phone_limit', ['max' => $this->tenant->booking_max_open_per_phone]);

            return false;
        }

        return true;
    }

    /** Checks the limits, re-checks offer and staff, then books (paid offers are held as pending payment). */
    private function attemptBooking(BookAppointment $booking, ?CustomerPackage $package = null): ?Appointment
    {
        // Every path to a booking passes here: no proven phone, no booking (Faz 4).
        if (! $this->phoneVerified()) {
            $this->step = 'details';

            return null;
        }
        if (! $this->withinLimits()) {
            $this->step = 'details'; // never leave a verified customer on the code screen

            return null;
        }

        $offer = $this->offer();
        // A chosen staff member who is gone must not silently become "anyone".
        $staff = $this->staffId ? $this->chosenStaff() : null;
        if ($offer === null || ($this->staffId && $staff === null)) {
            $this->staffId = null;
            $this->failBack(__('booking.errors.unavailable'));

            return null;
        }
        // A public action can be called without passing next(): no time picked, nothing to book.
        if (! $this->date || ! $this->time) {
            $this->failBack(__('booking.errors.pick_time'));

            return null;
        }

        try {
            return $booking->handle(
                $offer,
                $staff,
                CarbonImmutable::parse("{$this->date} {$this->time}", $this->tenant->timezone)->utc(),
                $this->customerData(),
                LocationMode::from($this->location),
                package: $package,
            );
        } catch (SlotTaken) {
            $this->failBack(__('booking.errors.taken'));
        } catch (SlotNotOffered $e) {
            $this->failBack(match ($e->reason) {
                SlotNotOffered::OFFER => __('booking.errors.unavailable'),
                SlotNotOffered::PACKAGE => __('booking.errors.package_unavailable'),
                default => __('booking.errors.taken'),
            });
        }

        return null;
    }

    /** The verified customer's package for this service that runs out soonest, if any. */
    private function usablePackage(Offer $offer): ?CustomerPackage
    {
        if (! $this->phoneVerified() || ! $this->date || ! $this->time) {
            return null;
        }
        $phone = PhoneNumber::normalize($this->phone);
        $startUtc = CarbonImmutable::parse("{$this->date} {$this->time}", $this->tenant->timezone)->utc();

        return CustomerPackage::query()->with('offer')
            ->whereHas('customer', fn ($query) => $query->where('phone', $phone))
            ->usableFor($offer, $startUtc)->first();
    }

    /** Only after phoneVerified(): the typed details as a verified customer. */
    private function customerData(): CustomerData
    {
        return new CustomerData(trim($this->name), (string) PhoneNumber::normalize($this->phone), trim($this->email) ?: null, verified: true);
    }

    /** A paid package or file: what the customer now has. */
    private function showPurchaseDone(Order $order): void
    {
        $offer = $order->offer;
        $note = null;
        $balance = CustomerPackage::query()->where('order_id', $order->id)->first();
        if ($offer->type === OfferType::Membership && $balance) {
            $format = fn ($at) => $at->setTimezone($this->tenant->timezone)->locale(app()->getLocale())->translatedFormat('j F Y');
            $note = __('booking.result.membership_ready', ['from' => $format($balance->starts_at), 'date' => $format($balance->expires_at)]);
        }
        if ($offer->type === OfferType::Package) {
            $note = $balance ? __('booking.result.package_ready', [
                'sessions' => $balance->sessions_total,
                'date' => $balance->expires_at->setTimezone($this->tenant->timezone)->locale(app()->getLocale())->translatedFormat('j F Y'),
            ]) : null;
        }

        // The result URL carries only the order id: the file link goes to the buyer's own device.
        $isBuyer = app(PhoneVerification::class)->isVerified((string) $order->customer->phone);
        $this->summary = [
            'offer' => $offer->name,
            'note' => $offer->type === OfferType::Digital && ! $isBuyer ? __('booking.download_elsewhere') : $note,
            'download' => $offer->type === OfferType::Digital && $isBuyer ? $order->downloadUrl() : null,
            'my' => $this->myBookingsUrl($order->customer),
        ];
        $this->step = 'done';
        $this->error = null;
    }

    /** Only for the buyer on their own device: the link itself still asks for the code elsewhere. */
    private function myBookingsUrl(Customer $customer): ?string
    {
        return app(PhoneVerification::class)->isVerified((string) $customer->phone) ? $customer->myBookingsUrl($this->tenant) : null;
    }

    private function showDone(Appointment $appointment): void
    {
        $offer = $appointment->offer;
        $local = $appointment->starts_at->setTimezone($this->tenant->timezone)->locale(app()->getLocale());
        $this->summary = [
            'offer' => $offer->name,
            'when' => $local->localFormat('day').', '.$local->localFormat('time'),
            'staff' => $appointment->staffMember->name,
            'where' => $appointment->location === LocationMode::Online ? __('public.locations.online') : (string) ($this->tenant->profile?->address ?? ''),
            'my' => $this->myBookingsUrl($appointment->customer),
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
            'dates' => $offer?->type === OfferType::Service ? $this->dates() : [],
            'times' => $offer?->type === OfferType::Service && $this->date ? $this->slots($offer) : [],
            'allowsBoth' => $offer?->location_mode === LocationMode::Both,
            'amountNow' => $offer?->amountDueNow(),
            'isDeposit' => $offer?->payment_mode === PaymentMode::Deposit,
            'consentText' => $offer && $this->step === 'consent' ? $this->consentText($offer) : null,
            'isService' => $offer?->type === OfferType::Service,
            'tenantName' => $this->tenant?->name,
            'tenantSlug' => $this->tenant?->slug,
            'offeredPackage' => $this->step === 'use_package' && $this->packageId ? CustomerPackage::query()->with('offer')->find($this->packageId) : null,
        ]);
    }

    private function failBack(string $message): void
    {
        $this->error = $message;
        $this->time = null;
        $this->step = $this->offer()?->type === OfferType::Service || $this->offerId === null ? 'pick' : 'details';
    }

    private function consentText(Offer $offer): ?string
    {
        if ($offer->type !== OfferType::Service) {
            return app(ConsentDocuments::class)->render($this->tenant, $offer, null, $offer->amountDueNow());
        }

        return $this->date && $this->time
            ? app(ConsentDocuments::class)->render($this->tenant, $offer, CarbonImmutable::parse("{$this->date} {$this->time}", $this->tenant->timezone)->utc(), $offer->amountDueNow())
            : null;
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
