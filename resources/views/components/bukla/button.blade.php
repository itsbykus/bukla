{{--
    Action button. Label starts with a verb ("Randevu al"). One primary per screen.
    variant: primary | secondary | ghost | whatsapp ; size: md (48px, phone default) | sm (inside cards).
    With href it renders a link styled as a button.
--}}
@props(['variant' => 'primary', 'size' => 'md', 'block' => false, 'href' => null, 'type' => 'button'])

@php
    $variant = in_array($variant, ['primary', 'secondary', 'ghost', 'whatsapp'], true) ? $variant : 'primary';
    $size = $size === 'sm' ? 'sm' : 'md';
    $classes = ['bk-btn', "bk-btn-{$variant}", "bk-btn-{$size}", 'bk-btn-block' => $block];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
