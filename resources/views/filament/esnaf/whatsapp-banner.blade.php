{{-- Shown on every esnaf panel page while the WhatsApp number is broken (not when the owner removed it).
     Brand tokens inline: custom Tailwind classes are not in the panel's CSS. --}}
<div role="alert" style="margin: 1rem 1rem 0; padding: 0.75rem 1rem; border-radius: var(--radius-md); background: var(--lokum); border: 1px solid var(--danger); font-size: 0.875rem">
    {{ __('whatsapp.banner') }} {{ $rule }}
    <a href="{{ $url }}" style="font-weight: 600; text-decoration: underline; color: inherit">{{ __('whatsapp.banner_link') }}</a>
</div>
