{{--
    Bukla logo: the curl "b" mark (docs/brand/logos/bukla-mark.svg, inline, currentColor) + the word.
    tone: brand (light backgrounds) | cream (dark or bukla backgrounds) | ink (one-colour print).
    Below 16px use mark-only. Never recolour, outline or re-set the word in another typeface.
--}}
@props(['size' => 32, 'tone' => 'brand', 'markOnly' => false])

@php
    $size = (int) $size;
    $tone = in_array($tone, ['brand', 'cream', 'ink'], true) ? $tone : 'brand';
    $markOnly = $markOnly || $size < 16;
@endphp

<span {{ $attributes->class(['bk-logo', "bk-logo-{$tone}"]) }}
      role="img" aria-label="{{ __('bukla.logo_label') }}"
      style="font-size: {{ round($size * 0.9) }}px; gap: {{ round($size * 0.12) }}px">
    <svg class="bk-mark" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 64 64" fill="none" aria-hidden="true" focusable="false">
        <path d="M20 54V17c0-7-7-10-11-6-3 3-1 8 3 7" stroke="currentColor" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="35" cy="41" r="13" stroke="currentColor" stroke-width="7"/>
    </svg>
    @unless ($markOnly)
        <span class="bk-logo-word" aria-hidden="true">bukla</span>
    @endunless
</span>
