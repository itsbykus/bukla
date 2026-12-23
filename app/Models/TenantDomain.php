<?php

namespace App\Models;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\TenantStatus;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A tenant's own domain (spec §6, §13). Served only once verified and while the plan allows it. */
class TenantDomain extends Model
{
    use BelongsToTenant;

    protected $fillable = ['domain', 'token', 'verified_at', 'last_checked_at', 'failed_checks'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime', 'last_checked_at' => 'immutable_datetime'];
    }

    public function txtName(): string
    {
        return "_bukla.{$this->domain}";
    }

    public function txtValue(): string
    {
        return "bukla-dogrulama={$this->token}";
    }

    /**
     * "https://Salon.Example.com/" → "salon.example.com" (scheme, path, port and a trailing dot
     * dropped, IDN to punycode). Null unless it is a public host name we do not own ourselves.
     */
    public static function normalize(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = rtrim((string) preg_replace('#[/?\#:].*$#', '', $host), '.');
        $ascii = $host === '' ? false : idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false || preg_match('/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}$/', $ascii) !== 1) {
            return null;
        }

        return self::isPlatformHost($ascii) ? null : $ascii;
    }

    /** Our own names: the app and site domains with their subdomains, and the app's own host. */
    public static function isPlatformHost(string $host): bool
    {
        foreach ([config('bukla.app_domain'), config('bukla.site_domain')] as $own) {
            if ($host === $own || str_ends_with($host, ".{$own}")) {
                return true;
            }
        }

        return $host === parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /** Another business has already proven this name. */
    public static function verifiedElsewhere(string $domain): bool
    {
        return Rls::bypass(fn () => DB::table('tenant_domains')->where('domain', $domain)->whereNotNull('verified_at')
            ->where('tenant_id', '!=', app(CurrentTenant::class)->id())->exists());
    }

    /** The active tenant a verified domain serves now, read outside any tenant context; null when none or not entitled. */
    public static function servedTenant(string $host): ?Tenant
    {
        $tenantId = Rls::bypass(fn () => DB::table('tenant_domains')->where('domain', strtolower($host))->whereNotNull('verified_at')->value('tenant_id'));
        $tenant = $tenantId ? Tenant::query()->whereKey($tenantId)->where('status', TenantStatus::Active)->first() : null;

        return $tenant && app(Entitlements::class)->can($tenant, Feature::CustomDomain) ? $tenant : null;
    }
}
