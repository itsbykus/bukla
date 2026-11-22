{{--
    Bio / Mağaza switch under the profile header (the container makes it sticky).
    Default is always bio; with shop-count 0 the Mağaza option is hidden.
    Alpine: binds to the variable named by `model` (default "view") in the surrounding x-data,
    so the page decides what a switch does (e.g. history.pushState to /{slug} or /{slug}/magaza).
--}}
@props(['value' => 'bio', 'shopCount' => 0, 'model' => 'view'])

@php
    $value = $value === 'shop' ? 'shop' : 'bio';
    $items = ['bio' => __('bukla.toggle.bio')];
    if ((int) $shopCount > 0) {
        $items['shop'] = __('bukla.toggle.shop', ['count' => (int) $shopCount]);
    }
@endphp

<div {{ $attributes->class('bk-toggle') }} role="tablist" aria-label="{{ __('bukla.toggle.label') }}">
    @foreach ($items as $id => $label)
        <button type="button" role="tab"
                @class(['bk-toggle-item', 'is-on' => $value === $id])
                aria-selected="{{ $value === $id ? 'true' : 'false' }}"
                x-on:click="{{ $model }} = '{{ $id }}'"
                x-bind:class="{ 'is-on': {{ $model }} === '{{ $id }}' }"
                x-bind:aria-selected="({{ $model }} === '{{ $id }}').toString()">{{ $label }}</button>
    @endforeach
</div>
