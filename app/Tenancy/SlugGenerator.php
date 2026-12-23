<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Str;

final class SlugGenerator
{
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 40;

    /**
     * Never a tenant slug: our own routes, Filament's panel routes (a slug equal to one
     * would shadow it, e.g. /panel/new), and likely future root paths and subdomains.
     */
    public const RESERVED = [
        // our own routes
        'admin', 'panel', 'api', 'app', 'www', 'magaza', 'randevularim', 'login', 'giris',
        'register', 'kayit', 'destek', 'yardim', 'blog', 'fiyatlar', 'hakkimizda', 'iletisim',
        'kvkk', 'yasal', 'gizlilik', 'sozlesme', 'odeme', 'webhook', 'storage', 'assets', 'livewire',
        'filament', 'up',
        // own hosts and brand names (getbukla.com reserves names before launch; site/src/slug-rules.json mirrors this list)
        'sites', 'domains', 'bukla', 'getbukla', 'hata', 'staging', 'dev', 'test',
        // Filament panel segments
        'new', 'logout', 'profile', 'password-reset', 'email-verification', 'email-change-verification',
        'multi-factor-authentication', 'push', 'google', 'parasut', 'fatura', 'gozunden-cik',
        // static files and infrastructure subdomains
        'static', 'cdn', 'css', 'js', 'fonts', 'build', 'vendor', 'images', 'img', 'mail', 'smtp',
        'imap', 'pop', 'ftp', 'ns1', 'ns2', 'status', 'docs',
    ];

    /** Valid slug: lowercase a-z/0-9 groups joined by single dashes. */
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Used when a name has no usable characters or is too short. */
    private const FILLER = 'isletme';

    /** Room left for a "-NNN" collision suffix. */
    private const SUFFIX_ROOM = 4;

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

    /** A suggestion that always passes the registration form's rules. */
    public function unique(string $name): string
    {
        $base = $this->fit(self::fromName($name));
        $slug = $base;

        for ($n = 2; ! $this->isAvailable($slug); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function fit(string $slug): string
    {
        if ($slug === '') {
            return self::FILLER;
        }

        if (strlen($slug) < self::MIN_LENGTH) {
            $slug .= '-'.self::FILLER;
        }

        $max = self::MAX_LENGTH - self::SUFFIX_ROOM;

        if (strlen($slug) > $max) {
            $cut = substr($slug, 0, $max);
            $lastDash = strrpos($cut, '-');
            $slug = $lastDash !== false && $lastDash >= self::MIN_LENGTH ? substr($cut, 0, $lastDash) : $cut;
        }

        return trim($slug, '-');
    }
}
