{{-- Bottom sheet on phones, centred dialog on wider screens. Never leaves the page. --}}
<div x-data="{ open: @entangle('open') }" x-on:keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="fixed inset-0 z-40 bg-ink/40" x-on:click="open = false" aria-hidden="true"></div>

    <div x-show="open" x-cloak role="dialog" aria-modal="true" aria-labelledby="booking-title"
         class="fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[90vh] max-w-[480px] flex-col gap-4 overflow-y-auto rounded-t-lg bg-surface-raised p-4 shadow-sheet sm:bottom-auto sm:top-1/2 sm:-translate-y-1/2 sm:rounded-lg"
         x-transition:enter="transition ease-out duration-[240ms] motion-reduce:transition-none"
         x-transition:enter-start="translate-y-full sm:translate-y-0 sm:opacity-0">

        <div class="flex items-start justify-between gap-3">
            <h2 id="booking-title" class="heading m-0">{{ $offer?->name ?? __('booking.title') }}</h2>
            <button type="button" class="bk-btn bk-btn-ghost bk-btn-sm" x-on:click="open = false" aria-label="{{ __('booking.close') }}">✕</button>
        </div>

        @if ($error)
            <p class="body m-0 rounded-sm bg-lokum p-3" role="alert">{{ $error }}</p>
        @endif

        @if ($offer && $step === 'pick')
            <p class="small m-0 text-ink-muted">
                {{ __('public.duration', ['minutes' => $offer->duration_minutes]) }} ·
                {{ App\Support\Money::of($offer->price_minor, $offer->currency)->format(app()->getLocale()) }}
            </p>

            @if ($staffOptions->count() > 1)
                <label class="flex flex-col gap-1">
                    <span class="label">{{ __('booking.staff') }}</span>
                    <select wire:model.live="staffId" class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3">
                        <option value="">{{ __('booking.anyone') }}</option>
                        @foreach ($staffOptions as $member)
                            <option value="{{ $member->id }}">{{ $member->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <div class="flex gap-2 overflow-x-auto pb-1" role="radiogroup" aria-label="{{ __('booking.day') }}">
                @foreach ($dates as $day)
                    <button type="button" role="radio" aria-checked="{{ $date === $day['date'] ? 'true' : 'false' }}"
                            @disabled(! $day['available'])
                            wire:click="$set('date', '{{ $day['date'] }}')"
                            @class(['bk-slot shrink-0 px-3', 'is-on' => $date === $day['date'], 'is-full' => ! $day['available']])>{{ $day['label'] }}</button>
                @endforeach
            </div>

            @if ($times === [])
                <p class="body m-0 text-ink-muted">{{ __('booking.no_times') }}</p>
            @else
                <x-bukla.time-slots :slots="$times" :value="$time" wire-model="time" />
            @endif

            @if ($allowsBoth)
                <div class="flex gap-2" role="radiogroup" aria-label="{{ __('booking.where') }}">
                    @foreach (['in_person', 'online'] as $mode)
                        <button type="button" role="radio" aria-checked="{{ $location === $mode ? 'true' : 'false' }}"
                                wire:click="$set('location', '{{ $mode }}')"
                                @class(['bk-btn bk-btn-sm', 'bk-btn-primary' => $location === $mode, 'bk-btn-secondary' => $location !== $mode])>{{ __('public.locations.'.$mode) }}</button>
                    @endforeach
                </div>
            @endif

            @error('time') <p class="small m-0 text-danger">{{ $message }}</p> @enderror
            <x-bukla.button block wire:click="next">{{ __('booking.continue') }}</x-bukla.button>
        @endif

        @if ($offer && $step === 'details')
            @if ($isService)
                <p class="body m-0">{{ \Carbon\CarbonImmutable::parse($date)->locale(app()->getLocale())->localFormat('day') }}, {{ str_replace(':', __('formats.time_separator'), (string) $time) }}</p>
            @else
                <p class="body m-0">{{ App\Support\Money::of($offer->price_minor, $offer->currency)->format(app()->getLocale()) }}</p>
            @endif
            <label class="flex flex-col gap-1">
                <span class="label">{{ __('booking.name') }}</span>
                <input type="text" wire:model="name" autocomplete="name" class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3">
                @error('name') <span class="small text-danger">{{ $message }}</span> @enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="label">{{ __('booking.phone') }}</span>
                <input type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" placeholder="0532 123 45 67" class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3">
                @error('phone') <span class="small text-danger">{{ $message }}</span> @enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="label">{{ __('booking.email') }}</span>
                <input type="email" wire:model="email" autocomplete="email" inputmode="email" class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3">
                <span class="small text-ink-muted">{{ __('booking.email_hint') }}</span>
                @error('email') <span class="small text-danger">{{ $message }}</span> @enderror
            </label>
            <p class="small m-0 text-ink-muted">
                {{ __('booking.privacy_note', ['name' => $tenantName]) }}
                <a href="{{ $kvkkUrl ?? route('public.kvkk', $tenantSlug) }}" target="_blank" rel="noopener" class="text-bukla">{{ __('booking.privacy_link') }}</a>
            </p>
            <x-bukla.button block wire:click="book" wire:loading.attr="disabled">{{ $amountNow && ! $amountNow->isZero() ? __('booking.continue') : __('booking.confirm') }}</x-bukla.button>
            @if ($isService)
                <x-bukla.button variant="ghost" block wire:click="back">{{ __('booking.back') }}</x-bukla.button>
            @endif
        @endif

        @if ($offer && $step === 'verify')
            @include('livewire.partials.verify-phone', ['verifyAction' => 'verify'])
        @endif

        @if ($offer && $step === 'use_package' && $offeredPackage)
            <p class="body m-0">{{ __($offeredPackage->isMembership() ? 'booking.package.intro_membership' : 'booking.package.intro', ['package' => $offeredPackage->offer->name]) }}</p>
            <x-bukla.button block wire:click="usePackage" wire:loading.attr="disabled">{{ $offeredPackage->remaining() === null ? __('booking.package.use_unlimited') : __('booking.package.use', ['left' => $offeredPackage->remaining()]) }}</x-bukla.button>
            <x-bukla.button variant="secondary" block wire:click="skipPackage">{{ __(($amountNow && ! $amountNow->isZero() ? 'booking.package.pay_instead' : 'booking.package.skip').($offeredPackage->isMembership() ? '_membership' : '')) }}</x-bukla.button>
        @endif

        @if ($offer && $step === 'consent')
            <p class="body m-0">{{ __('booking.consent.intro') }}</p>
            {{-- Plain text, always escaped here (the same text is stored on the order). --}}
            <div class="small max-h-48 overflow-y-auto whitespace-pre-wrap rounded-sm border border-line bg-surface-sunken p-3" tabindex="0" aria-label="{{ __('booking.consent.title') }}">{{ $consentText }}</div>
            <label class="flex items-start gap-2">
                <input type="checkbox" wire:model="consent" class="mt-1 size-5 accent-bukla">
                <span class="body">{{ $offer->type === App\Enums\OfferType::Digital ? __('booking.consent.accept_digital') : __('booking.consent.accept') }}</span>
            </label>
            @error('consent') <p class="small m-0 text-danger">{{ $message }}</p> @enderror
            <x-bukla.button block wire:click="pay" wire:loading.attr="disabled">
                {{ $isDeposit ? __('booking.pay_deposit', ['amount' => $amountNow->format(app()->getLocale())]) : __('booking.pay', ['amount' => $amountNow->format(app()->getLocale())]) }}
            </x-bukla.button>
            @if ($isService)
                <x-bukla.button variant="ghost" block wire:click="back">{{ __('booking.back') }}</x-bukla.button>
            @endif
        @endif

        @if ($step === 'pay' && $checkoutHtml)
            <p class="small m-0 text-ink-muted">{{ $isService ? __('booking.paying', ['minutes' => config('payments.hold_minutes')]) : __('booking.paying_purchase') }}</p>
            @include('payments.embedded-form', ['html' => $checkoutHtml])
            <x-bukla.button variant="ghost" block wire:click="cancelPayment">{{ __('booking.cancel_payment') }}</x-bukla.button>
        @endif

        @if ($step === 'result' && $result)
            <div class="flex flex-col gap-2" role="status">
                <p class="body m-0">{{ __('booking.result.'.$result) }}</p>
                <x-bukla.button block x-on:click="open = false">{{ __('booking.ok') }}</x-bukla.button>
            </div>
        @endif

        @if ($step === 'done' && $summary)
            <div class="flex flex-col gap-2">
                @if (array_key_exists('note', $summary))
                    <p class="heading m-0">{{ __('booking.result.purchased') }}</p>
                    <p class="body m-0">{{ $summary['offer'] }}</p>
                    @if ($summary['note'])
                        <p class="body m-0">{{ $summary['note'] }}</p>
                    @endif
                    @if ($summary['download'] ?? null)
                        <x-bukla.button block :href="$summary['download']">{{ __('booking.download') }}</x-bukla.button>
                        <p class="small m-0 text-ink-muted">{{ __('booking.download_hint', ['hours' => config('bukla.download_link_hours')]) }}</p>
                    @endif
                @else
                    <p class="heading m-0">{{ $result === 'paid' ? __('booking.result.paid') : __('booking.done') }}</p>
                    <p class="body m-0">{{ $summary['offer'] }} · {{ $summary['when'] }}</p>
                    <p class="small m-0 text-ink-muted">{{ $summary['staff'] }}@if ($summary['where']) · {{ $summary['where'] }}@endif</p>
                @endif
                @if ($summary['my'] ?? null)
                    <x-bukla.button variant="ghost" block :href="$summary['my']">{{ __('booking.my_bookings') }}</x-bukla.button>
                @endif
                <x-bukla.button block x-on:click="open = false">{{ __('booking.ok') }}</x-bukla.button>
            </div>
        @endif
    </div>
</div>
