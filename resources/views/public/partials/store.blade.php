{{-- Mağaza: search, category chips, two-column grid. One click per offer, no cart. --}}
@php
    $cards = $offers->map(fn ($offer) => [
        'offer' => $offer,
        'search' => mb_strtolower($offer->name.' '.$offer->category),
        'category' => $offer->category,
    ]);
@endphp

<div class="flex flex-col gap-3" x-data="{ q: '', cat: null }">
    <label class="sr-only" for="store-search">{{ __('public.search') }}</label>
    <input id="store-search" type="search" x-model="q" placeholder="{{ __('public.search') }}"
           class="body h-11 w-full rounded-sm border border-line-strong bg-surface-raised px-3 text-ink">

    @if ($categories->isNotEmpty())
        <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('public.all') }}">
            <x-bukla.button size="sm" variant="secondary" x-on:click="cat = null" x-bind:aria-pressed="(cat === null).toString()">{{ __('public.all') }}</x-bukla.button>
            @foreach ($categories as $category)
                <x-bukla.button size="sm" variant="secondary" x-on:click="cat = {{ \Illuminate\Support\Js::from($category) }}" x-bind:aria-pressed="(cat === {{ \Illuminate\Support\Js::from($category) }}).toString()">{{ $category }}</x-bukla.button>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3">
        @foreach ($cards as $card)
            @php($offer = $card['offer'])
            <div x-show="(!q || @js($card['search']).includes(q.toLocaleLowerCase('tr'))) && (cat === null || cat === @js($card['category']))">
                <x-bukla.offer-card
                    :type="$offer->type === App\Enums\OfferType::Service ? 'appointment' : $offer->type->value"
                    :title="$offer->name"
                    :price="App\Support\Money::of($offer->price_minor, $offer->currency)->format(app()->getLocale())"
                    :old-price="$offer->compare_at_price_minor ? App\Support\Money::of($offer->compare_at_price_minor, $offer->currency)->format(app()->getLocale()) : null"
                    :meta="match ($offer->type) {
                        App\Enums\OfferType::Package => __('public.package_meta', ['sessions' => $offer->session_count, 'days' => $offer->validity_days]),
                        App\Enums\OfferType::Membership => $offer->session_count ? __('public.membership_meta', ['sessions' => $offer->session_count]) : __('public.membership_unlimited'),
                        App\Enums\OfferType::Service => __('public.duration', ['minutes' => $offer->duration_minutes]).' · '.__('public.locations.'.($offer->location_mode?->value ?? 'in_person')),
                        default => null,
                    }"
                    :image="$offer->image_path ? Storage::disk('public')->url($offer->image_path) : null"
                    x-on:click="$dispatch('open-booking', { offerId: {{ $offer->id }} })"
                />
            </div>
        @endforeach
    </div>
</div>
