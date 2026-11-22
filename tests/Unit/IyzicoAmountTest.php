<?php

use App\Payments\Iyzico\IyzicoAmount;

it('writes kuruş as iyzico decimal strings', function (int $minor, string $text) {
    expect(IyzicoAmount::fromMinor($minor))->toBe($text);
})->with([
    [45000, '450.00'],
    [12345, '123.45'],
    [5, '0.05'],
    [0, '0.00'],
]);

it('reads iyzico decimal strings as kuruş', function (string|int|float $text, int $minor) {
    expect(IyzicoAmount::toMinor($text))->toBe($minor);
})->with([
    ['450.0', 45000],
    ['0.1', 10],
    ['1234.56', 123456],
    ['7', 700],
    [450, 45000],
]);

it('refuses amounts with more than two decimals', function () {
    IyzicoAmount::toMinor('1.234');
})->throws(InvalidArgumentException::class);
