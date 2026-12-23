<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Offer;
use App\Models\Tenant;
use App\Payments\Checkout\ConsentDocuments;
use App\Payments\Checkout\StartCheckout;
use App\Payments\PaymentProviderError;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The payment step behind a signed payment link: consent, then the provider's form. */
class PaymentLinkSheet extends Component
{
    // Set from the signed link only; the browser cannot change them.
    #[Locked]
    public string $tenantId;

    #[Locked]
    public int $offerId;

    #[Locked]
    public int $customerId;

    /** consent | pay | unavailable */
    #[Locked]
    public string $step = 'consent';

    public bool $consent = false;

    /** The provider's form markup, rendered unescaped: locked so the browser can never set it. */
    #[Locked]
    public ?string $checkoutHtml = null;

    public ?string $error = null;

    private ?Tenant $tenant = null;

    public function boot(): void
    {
        Rls::setBypass(false);
        $this->tenant = isset($this->tenantId) ? Tenant::query()->whereKey($this->tenantId)->where('status', 'active')->first() : null;
        abort_if($this->tenant === null && isset($this->tenantId), 404);
        if ($this->tenant) {
            app(CurrentTenant::class)->set($this->tenant);
        }
    }

    public function mount(): void
    {
        if (! $this->offer()?->isPurchasable()) {
            $this->step = 'unavailable';
        }
    }

    public function pay(StartCheckout $start, ConsentDocuments $documents): void
    {
        $offer = $this->offer();
        if ($this->step !== 'consent' || ! $offer?->isPurchasable()) {
            $this->step = 'unavailable';

            return;
        }
        $this->validate(['consent' => ['accepted']], ['consent.accepted' => __('booking.errors.consent')]);

        // Each attempt opens a provider session; a reloaded link starts at "consent" again.
        $throttle = "payment-link:{$this->tenant->id}:".request()->ip();
        if (RateLimiter::tooManyAttempts($throttle, $this->tenant->booking_attempts_per_hour)) {
            $this->error = __('booking.errors.too_many');

            return;
        }
        RateLimiter::hit($throttle, 3600);

        $customer = Customer::query()->findOrFail($this->customerId);
        try {
            $text = $documents->render($this->tenant, $offer, null, $offer->amountDueNow());
            $this->checkoutHtml = $start->forPurchase($offer, $customer, $text, (string) request()->ip())['session']->formHtml;
        } catch (PaymentProviderError) {
            $this->error = __('booking.errors.payment_unavailable');

            return;
        }
        $this->error = null;
        $this->step = 'pay';
    }

    public function render(ConsentDocuments $documents): View
    {
        $offer = $this->offer();

        return view('livewire.payment-link-sheet', [
            'offer' => $offer,
            'consentText' => $offer && $this->step === 'consent' ? $documents->render($this->tenant, $offer, null, $offer->amountDueNow()) : null,
        ]);
    }

    private function offer(): ?Offer
    {
        return Offer::query()->find($this->offerId);
    }
}
