{{--
    Store grid card. type: appointment | package | digital | membership (button text comes from it).
    No image → the type name on bukla-soft (never an empty grey box). One click to buy/book, no cart.
    Extra attributes (e.g. x-on:click / wire:click) go to the action button.
--}}
@props(['type' => 'appointment', 'title', 'price', 'meta' => null, 'oldPrice' => null, 'badge' => null, 'badgeTone' => 'safran', 'image' => null, 'cta' => null])

@php($type = in_array($type, ['appointment', 'package', 'digital', 'membership'], true) ? $type : 'appointment')

<article class="bk-offer">
    <div class="bk-offer-media">
        @if ($image)
            <img src="{{ $image }}" alt="" loading="lazy">
        @else
            <span class="bk-offer-kind">{{ __("bukla.offer.kind.{$type}") }}</span>
        @endif
        @if ($badge)
            <span class="bk-offer-badge"><x-bukla.badge :tone="$badgeTone">{{ $badge }}</x-bukla.badge></span>
        @endif
    </div>
    <div class="bk-offer-body">
        <h3 class="bk-offer-title">{{ $title }}</h3>
        @if ($meta)
            <p class="bk-offer-meta">{{ $meta }}</p>
        @endif
        <p class="bk-offer-price">
            <span>{{ $price }}</span>
            @if ($oldPrice)
                <s class="bk-offer-old">{{ $oldPrice }}</s>
            @endif
        </p>
        <x-bukla.button size="sm" block {{ $attributes->class('bk-offer-action') }}>{{ $cta ?? __("bukla.offer.cta.{$type}") }}</x-bukla.button>
    </div>
</article>
