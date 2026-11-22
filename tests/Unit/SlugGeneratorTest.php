<?php

use App\Tenancy\SlugGenerator;

it('transliterates Turkish', function () {
    expect(SlugGenerator::fromName('Kadir Berber Şükrü Ğİ'))->toBe('kadir-berber-sukru-gi');
});

it('lowercases dotted capital I correctly', function () {
    expect(SlugGenerator::fromName('İPEK ışık'))->toBe('ipek-isik');
});

it('treats reserved words as reserved', function () {
    expect(SlugGenerator::isReserved('magaza'))->toBeTrue()
        ->and(SlugGenerator::isReserved('admin'))->toBeTrue()
        ->and(SlugGenerator::isReserved('aysediyet'))->toBeFalse();
});
