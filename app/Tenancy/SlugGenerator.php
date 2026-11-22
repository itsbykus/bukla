<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Str;

final class SlugGenerator
{
    /** Words that are routes or likely future routes; never a tenant slug. */
    public const RESERVED = [
        'admin', 'panel', 'api', 'app', 'www', 'magaza', 'randevularim', 'login', 'giris',
        'register', 'kayit', 'destek', 'yardim', 'blog', 'fiyatlar', 'hakkimizda', 'iletisim',
        'kvkk', 'gizlilik', 'sozlesme', 'odeme', 'webhook', 'storage', 'assets', 'livewire',
        'filament', 'up', 'mail', 'static', 'cdn',
    ];

    /** Valid slug: lowercase a-z/0-9 groups joined by single dashes. */
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public static function fromName(string $name): string
    {
        return Str::slug($name, '-', 'tr');
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    public function isAvailable(string $slug): bool
    {
        return ! self::isReserved($slug) && ! Tenant::where('slug', $slug)->exists();
    }

    public function unique(string $name): string
    {
        $base = self::fromName($name);
        $slug = $base;

        for ($n = 2; ! $this->isAvailable($slug); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
