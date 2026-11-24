<?php

namespace App\Auth;

use App\Enums\MembershipRole;
use App\Models\PayoutProfile;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Two-step sign-in is required (spec §13; user's decision 2026-11-24) once money is involved:
 * for an owner of any business with payout details or its own payment account. Staff and a new
 * owner still finish setup in five minutes without it. Not asked while a superadmin views the panel.
 */
final class RequireOwnerMfa extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();
        if (Impersonation::active() || ! $user instanceof User || ! self::needs($user)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    public static function needs(User $user): bool
    {
        $owned = $user->tenants()->wherePivot('role', MembershipRole::Owner->value)->pluck('tenants.id');
        if ($owned->isEmpty()) {
            return false;
        }

        // Across all the owner's businesses, not only the one open now.
        return Rls::bypass(fn () => PayoutProfile::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $owned)->exists()
            || TenantPaymentAccount::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $owned)->exists());
    }

    public static function hasMfa(User $user): bool
    {
        return MultiFactorChallenge::make()->hasEnabledProviders($user);
    }

    /** For the payout pages: 2FA before payout details are entered at all. */
    public static function missingBeforePayout(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! Impersonation::active() && ! self::hasMfa($user);
    }
}
