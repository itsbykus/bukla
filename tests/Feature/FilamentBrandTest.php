<?php

use App\Support\BrandTokens;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Support\Colors\Color;

it('reads brand colours from docs/brand/tokens.json', function () {
    expect(BrandTokens::color('bukla'))->toBe('#0e5a4b')
        ->and(BrandTokens::color('bukla', 'dark'))->toBe('#4fc2a5')
        ->and(BrandTokens::color('on-bukla', 'dark'))->toBe('#0b1f1a');
});

it('fails loudly for an unknown token', function () {
    BrandTokens::color('yok');
})->throws(InvalidArgumentException::class);

it('brands both panels: bukla primary, Plus Jakarta Sans from our server, Bukla logo', function (string $id) {
    $panel = Filament::getPanel($id);

    expect($panel->getColors()['primary'])->toBe(Color::hex(BrandTokens::color('bukla')))
        ->and($panel->getFontFamily())->toBe('Plus Jakarta Sans')
        ->and($panel->getFontProvider())->toBe(LocalFontProvider::class)
        ->and($panel->getBrandName())->toBe('Bukla');
})->with(['admin', 'esnaf']);

it('renders the Bukla logo, the panel stylesheet hook and the theme sync on the login pages', function (string $url) {
    $this->get($url)
        ->assertOk()
        // Inline logo markup, not an <img> whose src happens to contain it.
        ->assertSee('<span class="bk-logo bk-logo-brand"', false)
        ->assertDontSee('alt="Bukla logo"', false)
        ->assertSee('id="bukla-theme-sync"', false)
        ->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.googleapis.com', false);
})->with(['/admin/login', '/panel/login']);

it('has Filament\'s own published assets so panels are styled', function () {
    expect(public_path('css/filament/filament/app.css'))->toBeFile()
        ->and(public_path('js/filament/filament/app.js'))->toBeFile()
        ->and(json_decode(file_get_contents(base_path('composer.json')), true)['scripts']['post-autoload-dump'])
        ->toContain('@php artisan filament:upgrade');
});
