<x-mail::message>
# {{ __('mail.digital.title', ['product' => $product]) }}

{{ __('mail.digital.body', ['seller' => $seller]) }}

<x-mail::button :url="$url">
{{ __('mail.digital.button') }}
</x-mail::button>

{{ __('mail.digital.expires', ['hours' => $hours]) }}

</x-mail::message>
