<?php

namespace App\Models;

use App\Billing\ApplyPlanLimits;
use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\PayoutProfileStatus;
use App\Enums\Profession;
use App\Enums\TenantStatus;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        // plan_code and status change only through changePlan()/changeStatus() (review M3).
        'name', 'slug', 'profession', 'locale', 'currency', 'timezone', 'country',
        'booking_min_notice_minutes', 'booking_max_advance_days', 'booking_slot_step_minutes',
        'booking_attempts_per_hour', 'booking_max_open_per_phone', 'cancel_notice_hours', 'reschedule_max', 'reminder_hours',
    ];

    protected $attributes = [
        'locale' => 'tr',
        'currency' => 'TRY',
        'timezone' => 'Europe/Istanbul',
        'country' => 'TR',
        'plan_code' => 'baslangic',
        'status' => 'active',
        'booking_min_notice_minutes' => 60,
        'booking_max_advance_days' => 60,
        'booking_slot_step_minutes' => 15,
        'booking_attempts_per_hour' => 5,
        'booking_max_open_per_phone' => 3,
        'cancel_notice_hours' => 24,
        'reschedule_max' => 1,
        'reminder_hours' => '[24,2]',
    ];

    protected function casts(): array
    {
        return [
            'profession' => Profession::class,
            'status' => TenantStatus::class,
            'booking_min_notice_minutes' => 'integer',
            'booking_max_advance_days' => 'integer',
            'booking_slot_step_minutes' => 'integer',
            'booking_attempts_per_hour' => 'integer',
            'booking_max_open_per_phone' => 'integer',
            'cancel_notice_hours' => 'integer',
            'reschedule_max' => 'integer',
            'reminder_hours' => 'array',
            'setup_completed_at' => 'immutable_datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_code', 'code');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')
            ->using(Membership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    // Tenant-owned data. Filament tenancy scopes the esnaf panel resources through these names.
    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** Paid services need a registered, active payout profile (iyzico sub-merchant). */
    public function canAcceptPayments(): bool
    {
        // Always fresh: the profile changes while a page that loaded the tenant is still open.
        $profile = $this->payoutProfile()->first();
        if ($profile !== null && $profile->status === PayoutProfileStatus::Active && $profile->provider_key !== null) {
            return true;
        }

        // Or its own provider account (Profesyonel, Faz 7).
        // The contract then names the seller from Sayfam, so the address and phone must be there.
        return app(Entitlements::class)->can($this, Feature::OwnPaymentProvider)
            && $this->paymentAccount()->whereNotNull('verified_at')->whereNull('removed_at')->exists()
            && (bool) $this->profile()->first()?->hasSellerContact();
    }

    public function paymentAccount(): HasOne
    {
        return $this->hasOne(TenantPaymentAccount::class);
    }

    public function payoutProfile(): HasOne
    {
        return $this->hasOne(PayoutProfile::class);
    }

    /** The plan changes only here: subscriptions, the superadmin and downgrades call it. */
    public function changePlan(string $code): void
    {
        $this->forceFill(['plan_code' => $code])->save();
        app(ApplyPlanLimits::class)->handle($this);
    }

    /** The page address to share: the verified own domain while the plan allows it, else bukla.app/{slug}. */
    public function publicUrl(): string
    {
        $domain = Rls::bypass(fn () => DB::table('tenant_domains')->where('tenant_id', $this->id)->whereNotNull('verified_at')->value('domain'));

        return $domain && TenantDomain::servedTenant($domain)?->is($this) ? "https://{$domain}" : route('public.bio', ['slug' => $this->slug]);
    }

    public function changeStatus(TenantStatus $status): void
    {
        $this->forceFill(['status' => $status])->save();
    }

    public function whatsapp(): HasOne
    {
        return $this->hasOne(WhatsAppConnection::class);
    }

    /** The tenant's own number can send this template now (connected, template approved by Meta). */
    public function whatsappReady(string $template): bool
    {
        $connection = app(CurrentTenant::class)->run($this, fn () => $this->whatsapp()->first());

        return $connection?->isConnected() === true && $connection->templateStatus($template, $this->locale) === 'APPROVED';
    }

    public function profile(): HasOne
    {
        return $this->hasOne(TenantProfile::class);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }
}
