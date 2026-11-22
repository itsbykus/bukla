<?php

namespace App\Http\Controllers;

use App\Support\BrandTokens;
use Illuminate\Http\JsonResponse;

/** PWA manifest (esnaf panel installs as an app). Name from config, colours from the brand tokens. */
final class ManifestController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('bukla.name'),
            'short_name' => config('bukla.name'),
            'start_url' => '/panel',
            'scope' => '/',
            'display' => 'standalone',
            'lang' => config('app.locale'),
            'theme_color' => BrandTokens::color('bukla'),
            'background_color' => BrandTokens::color('surface'),
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)->header('Content-Type', 'application/manifest+json');
    }
}
