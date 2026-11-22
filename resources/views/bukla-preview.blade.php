<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light" x-data="{ theme: 'light' }" x-bind:data-theme="theme">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('bukla.name') }} bileşenleri</title>
    @include('partials.app-icons')
    @vite('resources/css/app.css')
    @livewireStyles
</head>
<body>
<main class="mx-auto max-w-[480px] p-4 flex flex-col gap-6" x-data="{ view: 'bio', time: '10:00' }"
      x-on:slot-selected="time = $event.detail.time">
    <header class="flex items-center justify-between">
        <x-bukla.logo :size="32" />
        <x-bukla.button variant="secondary" size="sm" x-on:click="theme = theme === 'light' ? 'dark' : 'light'">Temayı değiştir</x-bukla.button>
    </header>

    <section class="flex flex-col gap-3">
        <h2 class="heading">Logo</h2>
        <div class="flex items-center gap-5">
            <x-bukla.logo :size="48" />
            <span class="inline-flex rounded-lg bg-bukla p-3"><x-bukla.logo tone="cream" :size="32" /></span>
            <x-bukla.logo tone="ink" :size="24" />
            <x-bukla.logo mark-only :size="14" />
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="heading">Düğmeler ve rozetler</h2>
        <x-bukla.button block>Randevu al</x-bukla.button>
        <div class="flex flex-wrap gap-2">
            <x-bukla.button variant="secondary">Linki kopyala</x-bukla.button>
            <x-bukla.button variant="ghost">Tümünü gör</x-bukla.button>
            <x-bukla.button variant="whatsapp">WhatsApp'tan yaz</x-bukla.button>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-bukla.badge tone="safran">Yeni</x-bukla.badge>
            <x-bukla.badge tone="bukla">Onaylandı</x-bukla.badge>
            <x-bukla.badge tone="danger">Gelmedi</x-bukla.badge>
            <x-bukla.badge>45 dk</x-bukla.badge>
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="heading">Bio / Mağaza</h2>
        <div class="sticky top-0 py-2 flex justify-center bg-surface"><x-bukla.view-toggle :shop-count="6" /></div>
        <p class="small text-ink-muted">Seçili görünüm: <span x-text="view"></span></p>
        <div x-show="view === 'bio'" class="flex flex-col gap-2">
            <x-bukla.link-button href="#" label="Instagram" sublabel="Günlük tarifler" />
            <x-bukla.link-button href="#" label="Fiyat listesi (PDF)" />
        </div>
        <div x-show="view === 'shop'" x-cloak class="grid grid-cols-2 gap-3">
            <x-bukla.offer-card type="appointment" title="Saç kesimi" price="400 ₺" meta="30 dk · Yüz yüze" />
            <x-bukla.offer-card type="package" title="4 seans diyet paketi" price="2.400 ₺" old-price="3.000 ₺" badge="%20 indirim" />
            <x-bukla.offer-card type="digital" title="30 günlük menü (PDF)" price="299 ₺" />
            <x-bukla.offer-card type="membership" title="Aylık takip" price="990 ₺" badge="Yeni" />
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="heading">Saatler</h2>
        <x-bukla.time-slots value="10:00" :slots="[
            ['time' => '09:30', 'full' => true], ['time' => '10:00', 'full' => false],
            ['time' => '10:30', 'full' => false], ['time' => '11:00', 'full' => true],
            ['time' => '14:30', 'full' => false], ['time' => '15:00', 'full' => false],
        ]" />
        <p class="small text-ink-muted">Seçilen: <span x-text="time.replace(':', '.')"></span></p>
    </section>

    <footer class="small text-ink-muted flex items-center gap-1">
        <x-bukla.logo mark-only :size="14" tone="ink" /> {{ __('bukla.built_with', ['brand' => 'bukla']) }}
    </footer>
</main>
@livewireScripts
</body>
</html>
