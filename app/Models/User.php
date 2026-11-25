<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Enums\TenantStatus;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'phone', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasLocalePreference, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected $attributes = [
        'is_superadmin' => false,
        'locale' => 'tr',
    ];

    /** Mail and notifications to this user go out in their panel language (Laravel switches to it while sending). */
    public function preferredLocale(): string
    {
        return in_array($this->locale, config('bukla.locales'), true) ? $this->locale : config('app.fallback_locale');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_superadmin' => 'boolean',
        ];
    }

    /** E-mails are case-insensitive identities; always stored lowercase. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)));
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'memberships')
            ->using(Membership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->is_superadmin,
            'esnaf' => true,
            default => false,
        };
    }

    public function getTenants(Panel $panel): Collection
    {
        return $this->tenants()->where('status', TenantStatus::Active)->get();
    }

    public function hasSuspendedTenant(): bool
    {
        return $this->tenants()->where('status', TenantStatus::Suspended)->exists();
    }

    public function isOwnerOf(Tenant $tenant): bool
    {
        return $this->tenants()->whereKey($tenant->getKey())->wherePivot('role', MembershipRole::Owner->value)->exists();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->tenants()
            ->whereKey($tenant->getKey())
            ->where('status', TenantStatus::Active)
            ->exists();
    }
}
