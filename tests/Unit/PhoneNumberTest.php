<?php

use App\Support\PhoneNumber;

it('normalizes Turkish mobile formats', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe('+905321234567');
})->with(['0532 123 45 67', '5321234567', '+90 (532) 123-45-67', '905321234567', '0090 532 123 45 67']);

it('accepts Turkish landlines', function () {
    expect(PhoneNumber::normalize('0216 123 45 67'))->toBe('+902161234567');
});

it('rejects junk and invalid numbers', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBeNull();
})->with(['', 'abc', '0532 123', '0123 456 78 90', '+1', '0532 123 45 678', '+90 132 123 45 67']);

it('keeps foreign E.164 numbers', function () {
    expect(PhoneNumber::normalize('+49 151 2345 6789'))->toBe('+4915123456789');
});

it('rejects foreign numbers with too many digits', function () {
    expect(PhoneNumber::normalize('+49 1234 5678 9012 3456'))->toBeNull();
});
