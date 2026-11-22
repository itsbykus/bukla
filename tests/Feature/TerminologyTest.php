<?php

use App\Enums\Profession;
use App\Support\Terminology;

it('uses Danışan for consulting professions', function () {
    expect(Terminology::for(Profession::Diyetisyen)->get('customer'))->toBe('Danışan')
        ->and(Terminology::for(Profession::Psikolog)->get('customers'))->toBe('Danışanlar');
});

it('uses Usta for salons', function () {
    expect(Terminology::for(Profession::Berber)->get('staff'))->toBe('Usta')
        ->and(Terminology::for(Profession::Kuafor)->get('staff_plural'))->toBe('Ustalar');
});

it('uses neutral terms for freelancers', function () {
    expect(Terminology::for(Profession::Freelancer)->get('customer'))->toBe('Müşteri')
        ->and(Terminology::for(Profession::Freelancer)->get('staff'))->toBe('Ekip üyesi');
});

it('defines every term for every profession group', function () {
    foreach (Profession::cases() as $profession) {
        foreach (['customer', 'customers', 'staff', 'staff_plural'] as $term) {
            expect(Terminology::for($profession)->get($term))->not->toStartWith('terms.');
        }
    }
});
