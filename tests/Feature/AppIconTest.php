<?php

use App\Support\BrandTokens;

it('ships the favicon and PWA icons at the right sizes', function (string $file, int $size) {
    $path = public_path("icons/{$file}");

    expect($path)->toBeFile();
    [$w, $h, $type] = getimagesize($path);
    expect([$w, $h, $type])->toBe([$size, $size, IMAGETYPE_PNG]);
})->with([
    ['icon-192.png', 192],
    ['icon-512.png', 512],
    ['icon-maskable-512.png', 512],
    ['apple-touch-icon.png', 180],
    ['favicon-32.png', 32],
]);

it('uses the brand app icon as the SVG favicon', function () {
    expect(public_path('favicon.svg'))->toBeFile()
        ->and(file_get_contents(public_path('favicon.svg')))->toBe(file_get_contents(base_path('docs/brand/logos/bukla-app-icon.svg')));
});

it('serves a web manifest built from config and brand tokens', function () {
    $manifest = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->json();

    expect($manifest['name'])->toBe('Bukla')
        ->and($manifest['theme_color'])->toBe(BrandTokens::color('bukla'))
        ->and($manifest['background_color'])->toBe(BrandTokens::color('surface'))
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($manifest['icons'])->firstWhere('purpose', 'maskable')['src'])->toBe('/icons/icon-maskable-512.png');
});

it('links the icons and manifest from the panels', function () {
    $this->get('/panel/login')
        ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
        ->assertSee('rel="apple-touch-icon" href="/icons/apple-touch-icon.png"', false)
        ->assertSee('name="theme-color" content="'.BrandTokens::color('bukla').'"', false);
});
