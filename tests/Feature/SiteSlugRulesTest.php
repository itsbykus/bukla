<?php

use App\Tenancy\SlugGenerator;

// getbukla.com (site/) reserves names before launch: its rules must never accept a name the app would refuse.
it('keeps the site slug rules equal to the app', function () {
    $rules = json_decode(file_get_contents(base_path('site/src/slug-rules.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($rules['reserved'])->toBe(SlugGenerator::RESERVED)
        ->and($rules['minLength'])->toBe(SlugGenerator::MIN_LENGTH)
        ->and($rules['maxLength'])->toBe(SlugGenerator::MAX_LENGTH)
        ->and('/'.$rules['pattern'].'/')->toBe(SlugGenerator::PATTERN)
        ->and(SlugGenerator::RESERVED)->toContain('sites', 'domains', 'bukla', 'getbukla');
});
