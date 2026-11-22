<?php

namespace App\Models;

use App\Enums\Profession;
use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'name', 'slug', 'profession', 'locale', 'currency', 'timezone', 'country', 'plan_code', 'status',
    ];

    protected $attributes = [
        'locale' => 'tr',
        'currency' => 'TRY',
        'timezone' => 'Europe/Istanbul',
        'country' => 'TR',
        'plan_code' => 'baslangic',
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'profession' => Profession::class,
            'status' => TenantStatus::class,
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

    public function profile(): HasOne
    {
        return $this->hasOne(TenantProfile::class);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }
}
