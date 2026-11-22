<?php

// docs/brand/README.md rule 1: colours, spacing, radii come from tokens.css variables, never hex copies.

it('builds the public stylesheet on the brand tokens and fonts', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain("@import '../../docs/brand/tokens.css'", "@import './fonts.css'")
        ->and($css)->toContain('--color-bukla: var(--bukla)', '--color-surface: var(--surface)', '--radius-pill: var(--radius-pill)')
        ->and($css)->toContain('[data-theme=dark]');
});

it('gives the panels the same tokens and fonts', function () {
    $css = file_get_contents(resource_path('css/bukla-panel.css'));

    expect($css)->toContain("@import '../../docs/brand/tokens.css'", "@import './fonts.css'");
});

it('hard-codes no hex colours in our stylesheets', function () {
    foreach (['app.css', 'bukla-panel.css', 'bukla-components.css'] as $file) {
        preg_match_all('/#[0-9a-fA-F]{3,8}\b/', file_get_contents(resource_path("css/{$file}")), $m);
        expect($m[0])->toBe([], "{$file} must use tokens");
    }
});

it('loads no third-party font service in the build', function () {
    expect(file_get_contents(base_path('vite.config.js')))->not->toContain('bunny', 'googleapis');
});
