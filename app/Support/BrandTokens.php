<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Brand token values for places that cannot use CSS variables (e.g. Filament's colour palette).
 * Single source: docs/brand/tokens.json. Never copy hex values into code.
 */
final class BrandTokens
{
    /** @var array<string, array{light: string, dark: string}>|null */
    private static ?array $colors = null;

    public static function color(string $name, string $theme = 'light'): string
    {
        $colors = self::$colors ??= self::load();

        return $colors[$name][$theme] ?? throw new InvalidArgumentException("Unknown brand colour token: {$name} ({$theme})");
    }

    /** @return array<string, array{light: string, dark: string}> */
    private static function load(): array
    {
        $json = json_decode(file_get_contents(base_path('docs/brand/tokens.json')), true, flags: JSON_THROW_ON_ERROR);

        return collect($json['color']['tokens'])
            ->filter(fn (array $t) => is_array($t['value'] ?? null))
            ->mapWithKeys(fn (array $t) => [$t['name'] => $t['value']])
            ->all();
    }
}
