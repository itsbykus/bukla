{{--
    One or two words of status or label. tone carries meaning:
    safran (Yeni, %20 indirim) | bukla (Onaylandı) | danger (İptal, Gelmedi; always a word) | neutral (Online, 45 dk).
--}}
@props(['tone' => 'neutral'])

@php($tone = in_array($tone, ['neutral', 'bukla', 'safran', 'danger'], true) ? $tone : 'neutral')

<span {{ $attributes->class(['bk-badge', "bk-badge-{$tone}"]) }}>{{ $slot }}</span>
