<?php

namespace App\Models;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Support\Money;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/** Anything a tenant sells: services (Faz 2), session packages and digital files (Faz 4). Memberships come in Faz 7. */
class Offer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'type', 'name', 'description', 'category', 'image_path', 'price_minor', 'compare_at_price_minor',
        'currency', 'duration_minutes', 'buffer_minutes', 'location_mode', 'payment_mode', 'deposit_minor', 'deposit_bps',
        'is_active', 'sort', 'session_count', 'validity_days', 'file_path', 'file_name',
    ];

    protected $attributes = [
        'type' => 'service', 'buffer_minutes' => 0, 'payment_mode' => 'unpaid', 'is_active' => true, 'sort' => 0,
    ];

    protected static function booted(): void
    {
        // A file offer may only point into its own tenant's folder (the path comes from the browser).
        $guard = function (Offer $offer): void {
            if ($offer->file_path !== null && ! self::ownsFilePath((string) $offer->tenant_id, $offer->file_path)) {
                throw new InvalidArgumentException('A digital file must live in the tenant\'s own folder.');
            }
        };
        static::creating($guard); // after BelongsToTenant filled tenant_id
        static::updating($guard);
    }

    /** "digital/{tenant}/name.pdf": the tenant's folder, no way out of it. */
    public static function ownsFilePath(string $tenantId, string $path): bool
    {
        return $tenantId !== '' && str_starts_with($path, "digital/{$tenantId}/")
            && ! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_contains($path, "\0");
    }

    protected function casts(): array
    {
        return [
            'type' => OfferType::class,
            'location_mode' => LocationMode::class,
            'payment_mode' => PaymentMode::class,
            'price_minor' => 'integer',
            'compare_at_price_minor' => 'integer',
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'deposit_minor' => 'integer',
            'deposit_bps' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
            'session_count' => 'integer',
            'validity_days' => 'integer',
        ];
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function staffMembers(): BelongsToMany
    {
        return $this->belongsToMany(StaffMember::class)->using(OfferStaffMember::class);
    }

    /** For a package: the services its sessions can be used for. */
    public function packageServices(): BelongsToMany
    {
        return $this->belongsToMany(Offer::class, 'package_services', 'package_id', 'service_id')->using(PackageService::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** What the customer pays at booking: full price, the deposit (fixed or a share of the price), or nothing. */
    public function amountDueNow(): Money
    {
        $price = Money::of($this->price_minor, $this->currency);

        return match ($this->payment_mode) {
            PaymentMode::Full => $price,
            PaymentMode::Deposit => $this->deposit_minor !== null
                ? Money::of($this->deposit_minor, $this->currency)
                : $price->percentage((int) $this->deposit_bps),
            default => Money::of(0, $this->currency),
        };
    }

    /** Packages and digital files: sold online only, so only while payments work and the plan has the feature. */
    public function isPurchasable(): bool
    {
        $feature = match ($this->type) {
            OfferType::Package => Feature::SessionPackages,
            OfferType::Digital => Feature::DigitalProducts,
            default => null,
        };

        return $feature !== null && $this->is_active
            && app(Entitlements::class)->can($this->tenant, $feature) && $this->tenant->canAcceptPayments();
    }

    public function validityEndsFrom(CarbonImmutable $paidAt): CarbonImmutable
    {
        return $paidAt->addDays((int) $this->validity_days);
    }

    public function isBookableService(): bool
    {
        return $this->type === OfferType::Service && $this->is_active && $this->duration_minutes > 0;
    }
}
