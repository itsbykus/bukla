{{-- "Randevularım" (spec §7 step 7): the tenant's look, then the phone-verified list. --}}
<x-public.layout :title="__('my_bookings.title').' · '.$tenant->name" :description="$profile->headline">
    @if ($theme)
        <style>
            [data-tenant-theme] { --bukla: {{ $theme['light']['bukla'] }}; --bukla-soft: {{ $theme['light']['bukla-soft'] }}; --on-bukla: {{ $theme['light']['on-bukla'] }}; --focus-ring: var(--bukla); }
            [data-theme="dark"] [data-tenant-theme] { --bukla: {{ $theme['dark']['bukla'] }}; --bukla-soft: {{ $theme['dark']['bukla-soft'] }}; --on-bukla: {{ $theme['dark']['on-bukla'] }}; }
        </style>
    @endif
    <div class="mx-auto flex min-h-screen max-w-[480px] flex-col" @if ($themeId) data-tenant-theme="{{ $themeId }}" @endif>
        <header class="flex flex-col items-center gap-1 bg-bukla-soft px-4 pb-4 pt-6 text-center">
            <a href="{{ $bioUrl }}" class="title m-0 text-ink no-underline">{{ $tenant->name }}</a>
            <h1 class="heading m-0">{{ __('my_bookings.title') }}</h1>
        </header>
        <main class="flex flex-1 flex-col gap-5 px-4 pb-6 pt-4">
            <livewire:my-bookings :tenant-id="$tenant->id" :prefill-phone="$prefillPhone" />
        </main>
        @include('public.partials.legal-footer')
    </div>
</x-public.layout>
