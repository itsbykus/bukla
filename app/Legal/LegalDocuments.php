<?php

namespace App\Legal;

use App\Customers\PhoneVerification;
use App\Enums\MembershipRole;
use App\Models\PayoutProfile;
use App\Models\Tenant;
use App\Models\TenantProfile;
use InvalidArgumentException;

/**
 * The legal text registry (spec §3, §14): one place for every text, its version and its
 * country/language variant. Texts are plain text; whoever shows them escapes them.
 */
final class LegalDocuments
{
    /** @return list<string> */
    public static function keys(?string $scope = null): array
    {
        return array_keys(array_filter(config('legal.documents'), fn (array $doc) => $scope === null || $doc['scope'] === $scope));
    }

    public static function version(string $key): string
    {
        return self::document($key)['version'];
    }

    public static function scope(string $key): string
    {
        return self::document($key)['scope'];
    }

    public static function title(string $key): string
    {
        self::document($key);

        return __("legal.titles.{$key}");
    }

    /** Falls back to TR/tr when the tenant's country or language has no text of its own yet. */
    public static function render(string $key, array $data = [], string $country = 'TR', string $locale = 'tr'): string
    {
        self::document($key);
        $view = 'legal.'.strtolower($country).".{$locale}.{$key}";
        $note = null;
        if (! view()->exists($view)) {
            $view = "legal.tr.tr.{$key}";
            // e.g. an English page: the text is the Turkish one until a lawyer approves a translation.
            $note = $locale === 'tr' ? null : __('legal.turkish_only', [], $locale);
        }

        $text = trim(view($view, $data + self::common())->render());
        $text = $note === null ? $text : $note."\n\n".$text;

        return config('legal.draft') ? __('legal.draft_banner')."\n\n".$text : $text;
    }

    /**
     * The seller in texts made in the tenant's name: the marketplace profile when there is one,
     * otherwise the business with its owner's login e-mail. Runs in the tenant's context.
     *
     * @return array{seller: array{name: string, address: string, phone: string, email: string}, slug: string}
     */
    public static function tenantData(Tenant $tenant): array
    {
        $payout = PayoutProfile::query()->first();
        $profile = TenantProfile::query()->first();
        $person = trim("{$payout?->contact_name} {$payout?->contact_surname}");

        return [
            'seller' => [
                'name' => $payout?->legal_company_title ?: ($person === '' || $person === $tenant->name ? $tenant->name : "{$tenant->name} ({$person})"),
                'address' => $payout?->address ?? $profile?->address ?? '-',
                'phone' => $profile?->whatsapp_phone ?? $payout?->gsm_number ?? '-',
                'email' => $payout?->email ?? $tenant->users()->wherePivot('role', MembershipRole::Owner->value)->value('email') ?? '-',
            ],
            'slug' => $tenant->slug,
        ];
    }

    /**
     * Every cookie a public page may set (spec §14): nothing that tracks. The cookie policy
     * lists these, and a test keeps public pages to them.
     *
     * @return array<string, array{purpose: string, lifetime: string}>
     */
    public static function cookies(): array
    {
        return [
            config('session.cookie') => ['purpose' => __('legal.cookies.session'), 'lifetime' => __('legal.cookies.minutes', ['n' => config('session.lifetime')])],
            'XSRF-TOKEN' => ['purpose' => __('legal.cookies.xsrf'), 'lifetime' => __('legal.cookies.minutes', ['n' => config('session.lifetime')])],
            PhoneVerification::COOKIE => ['purpose' => __('legal.cookies.phones'), 'lifetime' => __('legal.cookies.days', ['n' => config('bukla.otp.remember_days')])],
        ];
    }

    /** @return array<string, mixed> */
    private static function common(): array
    {
        return [
            'platform' => config('bukla.name'),
            'appDomain' => config('bukla.app_domain'),
            'company' => config('legal.company'),
            'retention' => config('legal.retention'),
            'requestDays' => config('legal.request_days'),
            'cookies' => self::cookies(),
        ];
    }

    /** @return array{version: string, scope: string} */
    private static function document(string $key): array
    {
        return config("legal.documents.{$key}") ?? throw new InvalidArgumentException("Unknown legal document: {$key}");
    }
}
