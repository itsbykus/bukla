<?php

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

it('builds the s3 disk for digital files', function () {
    $disk = Storage::build([
        'driver' => 's3',
        'key' => 'k',
        'secret' => 's',
        'region' => 'eu-central',
        'bucket' => 'b',
        'endpoint' => 'https://fsn1.your-objectstorage.com',
        'use_path_style_endpoint' => true,
    ]);

    expect($disk)->toBeInstanceOf(AwsS3V3Adapter::class);
});

it('never sends personal data to error tracking', function () {
    expect(config('sentry.send_default_pii'))->toBeFalse();
});
