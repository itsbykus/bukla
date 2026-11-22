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

    /** @var array<string, array{name: string, light: array<string, string>, dark: array<string, string>}>|null */
    private static ?array $tenantThemes = null;

    public static function color(string $name, string $theme = 'light'): string
    {
        $colors = self::$colors ??= self::load();

        return $colors[$name][$theme] ?? throw new InvalidArgumentException("Unknown brand colour token: {$name} ({$theme})");
    }

    /**
     * Theme colours an esnaf may pick for their page (brand book "Esnaf tema rengi"), keyed by id;
     * the first one is the default. Each overrides only bukla, bukla-soft and on-bukla.
     *
     * @return array<string, array{name: string, light: array<string, string>, dark: array<string, string>}>
     */
    public static function tenantThemes(): array
    {
        return self::$tenantThemes ??= collect(self::json()['color']['tenantThemes']['options'])
            ->mapWithKeys(function (array $o) {
                // Values are written into a <style> block: accept plain hex colours only.
                foreach ([...array_values($o['value']['light']), ...array_values($o['value']['dark'])] as $hex) {
                    preg_match('/^#[0-9a-f]{6}$/', $hex) === 1 or throw new InvalidArgumentException("Invalid theme colour: {$hex}");
                }

                return [$o['id'] => ['name' => $o['name'], 'light' => $o['value']['light'], 'dark' => $o['value']['dark']]];
            })
            ->all();
    }

    /** @return array<string, mixed> */
    private static function json(): array
    {
        return json_decode(file_get_contents(base_path('docs/brand/tokens.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{light: string, dark: string}> */
    private static function load(): array
    {
        return collect(self::json()['color']['tokens'])
            ->filter(fn (array $t) => is_array($t['value'] ?? null))
            ->mapWithKeys(fn (array $t) => [$t['name'] => $t['value']])
            ->all();
    }
}
