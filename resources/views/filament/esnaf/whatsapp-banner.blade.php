{{-- Shown on every esnaf panel page while the WhatsApp number is broken (not when the owner removed it). --}}
<div role="alert" class="mx-4 mt-4 rounded-lg border border-danger-300 bg-danger-50 px-4 py-3 text-sm text-danger-800 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">
    {{ __('whatsapp.banner') }} {{ $rule }}
    <a href="{{ $url }}" class="font-semibold underline">{{ __('whatsapp.banner_link') }}</a>
</div>
