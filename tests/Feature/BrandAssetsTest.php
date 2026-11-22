<?php

use Illuminate\Support\Facades\File;

// Fonts are served from our own server (KVKK: no visitor IP to Google; fewer external deps).

it('ships both font families with their OFL licenses', function () {
    foreach ([
        'bricolage-grotesque/bricolage-grotesque-latin-standard-normal.woff2',
        'bricolage-grotesque/bricolage-grotesque-latin-ext-standard-normal.woff2',
        'bricolage-grotesque/OFL.txt',
        'plus-jakarta-sans/plus-jakarta-sans-latin-wght-normal.woff2',
        'plus-jakarta-sans/plus-jakarta-sans-latin-ext-wght-normal.woff2',
        'plus-jakarta-sans/OFL.txt',
    ] as $file) {
        expect(public_path("fonts/{$file}"))->toBeFile();
    }
});

it('declares swap-displayed font faces that cover Turkish letters and the lira sign', function () {
    $css = file_get_contents(resource_path('css/fonts.css'));

    expect(substr_count($css, '@font-face'))->toBe(4)
        ->and(substr_count($css, 'font-display: swap'))->toBe(4)
        ->and($css)->toContain('font-weight: 500 800', 'font-weight: 400 700')
        // ğ Ğ (U+011E-011F), ş Ş (U+015E-015F), İ ı (U+0130-0131) and ₺ (U+20BA) are in latin-ext.
        ->and($css)->toContain('U+0100-02BA', 'U+20AD-20C0');
});

it('never links to Google Fonts', function () {
    $hits = collect(['resources', 'public', 'app', 'config'])
        ->flatMap(fn ($dir) => File::allFiles(base_path($dir)))
        ->reject(fn ($f) => str_contains($f->getPathname(), DIRECTORY_SEPARATOR.'build'.DIRECTORY_SEPARATOR))
        ->filter(fn ($f) => in_array($f->getExtension(), ['css', 'php', 'js', 'html'], true))
        ->filter(fn ($f) => str_contains(file_get_contents($f->getPathname()), 'fonts.googleapis.com'))
        ->map(fn ($f) => $f->getRelativePathname())
        ->values()->all();

    expect($hits)->toBe([]);
});
