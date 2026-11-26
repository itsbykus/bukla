{{--
    Tenant public page (spec §6, approved design A): profile header, sticky Bio/Mağaza switch
    (default Bio), instant switch with its own address via history.pushState.
--}}
<x-public.layout :title="$tenant->name" :description="$profile->headline">
    @if ($theme)
        {{-- Esnaf theme colour (brand book): overrides only the bukla tokens, on this container. Values are validated hex. --}}
        <style>
            [data-tenant-theme] { --bukla: {{ $theme['light']['bukla'] }}; --bukla-soft: {{ $theme['light']['bukla-soft'] }}; --on-bukla: {{ $theme['light']['on-bukla'] }}; --focus-ring: var(--bukla); }
            [data-theme="dark"] [data-tenant-theme] { --bukla: {{ $theme['dark']['bukla'] }}; --bukla-soft: {{ $theme['dark']['bukla-soft'] }}; --on-bukla: {{ $theme['dark']['on-bukla'] }}; }
        </style>
    @endif
    <div class="mx-auto flex min-h-screen max-w-[480px] flex-col"
         @if ($themeId) data-tenant-theme="{{ $themeId }}" @endif
         data-initial-view="{{ $initialView }}"
         x-data="{
             view: @js($initialView === 'store' ? 'shop' : 'bio'),
             urls: { bio: @js($bioUrl), shop: @js($storeUrl) },
             init() {
                 this.$watch('view', v => { if (location.pathname !== this.urls[v]) history.pushState({ view: v }, '', this.urls[v]) });
                 window.addEventListener('popstate', e => { this.view = e.state?.view ?? (location.pathname.endsWith('/magaza') ? 'shop' : 'bio') });
             },
         }">

        <header class="flex flex-col items-center gap-2 bg-bukla-soft px-4 pb-4 pt-6 text-center">
            @if ($profile->avatar_path)
                <img src="{{ Storage::disk('public')->url($profile->avatar_path) }}" alt="" class="size-20 rounded-pill object-cover">
            @else
                <span class="title flex size-20 items-center justify-center rounded-pill bg-surface-raised text-bukla" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}
                </span>
            @endif
            <h1 class="title m-0">{{ $tenant->name }}</h1>
            @if ($profile->headline && $profile->headline !== $tenant->name)
                <p class="small m-0 text-ink-muted">{{ $profile->headline }}</p>
            @endif
        </header>

        @if ($storeCount > 0)
            <nav class="sticky top-0 z-10 flex justify-center bg-surface py-3">
                <x-bukla.view-toggle :value="$initialView === 'store' ? 'shop' : 'bio'" :shop-count="$storeCount" />
            </nav>
        @endif

        <main class="flex flex-1 flex-col gap-5 px-4 pb-6 pt-4">
            <section x-show="view === 'bio'" @if ($initialView !== 'bio') x-cloak @endif>
                @include('public.partials.bio')
            </section>
            @if ($storeCount > 0)
                <section x-show="view === 'shop'" @if ($initialView !== 'store') x-cloak @endif>
                    @include('public.partials.store')
                </section>
            @endif
        </main>

        @if ($showBranding)
            <footer class="small flex items-center justify-center gap-1 pb-6 text-ink-muted">
                <x-bukla.logo mark-only tone="ink" :size="14" />
                {{ __('bukla.built_with', ['brand' => mb_strtolower(config('bukla.name'))]) }}
            </footer>
        @endif
        @include('public.partials.legal-footer')

        <livewire:booking-sheet :tenant-id="$tenant->id" :order-id="$paymentOrderId" :kvkk-url="$kvkkUrl" />
    </div>
</x-public.layout>
