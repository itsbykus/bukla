{{--
    One row of the Bio link list: full width, pill shaped. Never used for booking
    ("Randevu al" is always a primary button).
--}}
@props(['href', 'label', 'sublabel' => null])

<a href="{{ $href }}" {{ $attributes->merge(['class' => 'bk-link']) }}>
    <span class="bk-link-text">
        <span class="bk-link-label">{{ $label }}</span>
        @if ($sublabel)
            <span class="bk-link-sub">{{ $sublabel }}</span>
        @endif
    </span>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>
</a>
