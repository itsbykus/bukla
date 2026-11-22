<?php

use Illuminate\Support\Facades\Blade;

function render(string $blade, array $data = []): string
{
    return Blade::render($blade, $data);
}

it('renders the logo as an inline mark plus the lowercase word', function () {
    $html = render('<x-bukla.logo :size="32" />');

    expect($html)->toContain('role="img"', 'aria-label="Bukla"', '<svg', 'M20 54V17', 'bk-logo-brand', '>bukla<');
});

it('renders only the mark when asked and in the chosen tone', function () {
    $html = render('<x-bukla.logo mark-only tone="cream" :size="14" />');

    expect($html)->toContain('bk-logo-cream', '<svg')->not->toContain('bk-logo-word');
});

it('renders buttons as variants and sizes, defaulting to type=button', function () {
    expect(render('<x-bukla.button>Randevu al</x-bukla.button>'))->toContain('bk-btn bk-btn-primary bk-btn-md', 'type="button"', 'Randevu al')
        ->and(render('<x-bukla.button variant="secondary" size="sm" block>Linki kopyala</x-bukla.button>'))->toContain('bk-btn-secondary', 'bk-btn-sm', 'bk-btn-block')
        ->and(render('<x-bukla.button href="/x">Git</x-bukla.button>'))->toContain('<a', 'href="/x"');
});

it('renders badges by tone', function () {
    expect(render('<x-bukla.badge tone="safran">Yeni</x-bukla.badge>'))->toContain('bk-badge bk-badge-safran', 'Yeni')
        ->and(render('<x-bukla.badge>Online</x-bukla.badge>'))->toContain('bk-badge-neutral');
});

it('renders the view toggle with the shop count and hides the shop when empty', function () {
    $html = render('<x-bukla.view-toggle value="bio" :shop-count="6" />');

    expect($html)->toContain('role="tablist"', __('bukla.toggle.label'), 'Bio', 'Mağaza · 6', 'aria-selected="true"')
        ->and(render('<x-bukla.view-toggle :shop-count="0" />'))->not->toContain('Mağaza');
});

it('renders a link button with label, sublabel and chevron', function () {
    expect(render('<x-bukla.link-button href="https://instagram.com/x" label="Instagram" sublabel="Günlük tarifler" />'))
        ->toContain('class="bk-link"', 'href="https://instagram.com/x"', 'Instagram', 'Günlük tarifler', 'M9 6l6 6-6 6');
});

it('derives the offer card action and placeholder from the offer type', function () {
    $html = render('<x-bukla.offer-card type="appointment" title="Saç kesimi" price="400 ₺" meta="30 dk · Yüz yüze" />');

    expect($html)->toContain('<article class="bk-offer"', 'Saç kesimi', '400 ₺', '30 dk · Yüz yüze', __('bukla.offer.cta.appointment'), __('bukla.offer.kind.appointment'))
        ->and(render('<x-bukla.offer-card type="membership" title="Aylık" price="990 ₺" old-price="1.200 ₺" badge="%20 indirim" />'))
        ->toContain(__('bukla.offer.cta.membership'), '<s class="bk-offer-old">1.200 ₺</s>', 'bk-badge-safran');
});

it('renders time slots with 14.30 times, the selected one, and full ones read as "dolu"', function () {
    $html = render('<x-bukla.time-slots :slots="$slots" value="10:00" />', [
        'slots' => [['time' => '09:30', 'full' => true], ['time' => '10:00', 'full' => false], ['time' => '14:30', 'full' => false]],
    ]);

    expect($html)->toContain('role="radiogroup"', '>14.30<', 'aria-label="09.30, '.__('bukla.slots.full').'"', 'is-full', 'disabled')
        ->and($html)->toMatch('/class="bk-slot is-on"[^>]*aria-checked="true"|aria-checked="true"[^>]*class="bk-slot is-on"/');
});

it('serves the component preview only in the local environment', function () {
    $this->get('/_bukla')->assertNotFound();

    app()->detectEnvironment(fn () => 'local');
    $this->get('/_bukla')->assertOk()->assertSee('bukla')->assertSee('Mağaza · 6');
});
