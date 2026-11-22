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
        ->assertSee('bk-logo', false)
        ->assertSee('id="bukla-theme-sync"', false)
        ->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.googleapis.com', false);
})->with(['/admin/login', '/panel/login']);
