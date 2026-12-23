<?php

use App\Tenancy\SlugGenerator;

// getbukla.com (site/) reserves names before launch: its rules must never accept a name the app would refuse.
it('keeps the site slug rules equal to the app', function () {
    $rules = json_decode(file_get_contents(base_path('site/src/slug-rules.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($rules['reserved'])->toBe(SlugGenerator::RESERVED)
        ->and($rules['minLength'])->toBe(SlugGenerator::MIN_LENGTH)
        ->and($rules['maxLength'])->toBe(SlugGenerator::MAX_LENGTH)
        ->and('/'.$rules['pattern'].'/')->toBe(SlugGenerator::PATTERN)
        ->and(SlugGenerator::RESERVED)->toContain('sites', 'domains', 'bukla', 'getbukla', 'hata', 'staging', 'dev', 'test');
});

// site/.env holds the Cloudflare token and site/.dev.vars local secrets: the app image must never carry them.
it('keeps the site folder out of the app image', function () {
    $lines = array_map('trim', file(base_path('.dockerignore')));

    expect($lines)->toContain('site');
});
