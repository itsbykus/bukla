{{--
    Time picker grid (4 columns, 44px). slots: list of ['time' => 'HH:MM', 'full' => bool]; shown as "14.30".
    A full slot is struck through, disabled and read as "dolu" — never only faded.
    Binding: `wire-model` → wire:click="$set(...)"; otherwise dispatches a `slot-selected` event with the time.
--}}
@props(['slots' => [], 'value' => null, 'wireModel' => null, 'label' => null])

<div {{ $attributes->class('bk-slots') }} role="radiogroup" aria-label="{{ $label ?? __('bukla.slots.label') }}">
    @foreach ($slots as $slot)
        @php
            $time = $slot['time'];
            $shown = str_replace(':', __('formats.time_separator'), $time);
            $full = (bool) ($slot['full'] ?? false);
            $on = $value === $time;
        @endphp
        <button type="button" role="radio"
                @class(['bk-slot', 'is-on' => $on, 'is-full' => $full])
                aria-checked="{{ $on ? 'true' : 'false' }}"
                @if ($full)
                    disabled aria-label="{{ $shown }}, {{ __('bukla.slots.full') }}"
                @elseif ($wireModel)
                    wire:click="$set('{{ $wireModel }}', '{{ $time }}')"
                @else
                    x-on:click="$dispatch('slot-selected', { time: '{{ $time }}' })"
                @endif
        >{{ $shown }}</button>
    @endforeach
</div>
