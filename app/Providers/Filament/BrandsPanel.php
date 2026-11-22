<?php

namespace App\Providers\Filament;

use App\Support\BrandTokens;
use Filament\FontProviders\LocalFontProvider;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Bukla branding shared by the superadmin and esnaf panels (docs/brand/README.md rule 4):
 * primary palette generated from the bukla token, Plus Jakarta Sans served by us
 * (LocalFontProvider loads nothing external), the Bukla logo, and the brand stylesheet.
 */
final class BrandsPanel
{
    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->brandName(config('bukla.name'))
            // HtmlString: a plain string would be treated as an image URL.
            ->brandLogo(fn () => new HtmlString(Blade::render('<x-bukla.logo :size="28" />')))
            ->brandLogoHeight('2rem')
            ->colors(['primary' => Color::hex(BrandTokens::color('bukla'))])
            ->font('Plus Jakarta Sans', provider: LocalFontProvider::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.bukla-head'));
    }
}
