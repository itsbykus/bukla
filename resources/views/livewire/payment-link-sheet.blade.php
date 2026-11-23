<div class="flex flex-col gap-4">
    @if ($offer)
        <div class="flex flex-col rounded-lg border border-line bg-surface-raised p-4">
            <p class="body m-0 font-semibold">{{ $offer->name }}</p>
            <p class="heading m-0">{{ App\Support\Money::of($offer->price_minor, $offer->currency)->format(app()->getLocale()) }}</p>
        </div>
    @endif

    @if ($step === 'unavailable')
        <p class="body m-0">{{ __('payment_link.unavailable') }}</p>
    @elseif ($step === 'consent')
        <p class="body m-0">{{ __('booking.consent.intro') }}</p>
        <div class="small max-h-48 overflow-y-auto whitespace-pre-wrap rounded-sm border border-line bg-surface-sunken p-3" tabindex="0" aria-label="{{ __('booking.consent.title') }}">{{ $consentText }}</div>
        <label class="flex items-start gap-2">
            <input type="checkbox" wire:model="consent" class="mt-1 size-5 accent-bukla">
            <span class="body">{{ $offer->type === App\Enums\OfferType::Digital ? __('booking.consent.accept_digital') : __('booking.consent.accept') }}</span>
        </label>
        @error('consent') <p class="small m-0 text-danger">{{ $message }}</p> @enderror
        @if ($error) <p class="small m-0 text-danger" role="alert">{{ $error }}</p> @endif
        <x-bukla.button block wire:click="pay" wire:loading.attr="disabled">{{ __('payment_link.pay') }}</x-bukla.button>
    @elseif ($step === 'pay' && $checkoutHtml)
        @include('payments.embedded-form', ['html' => $checkoutHtml])
    @endif
</div>
