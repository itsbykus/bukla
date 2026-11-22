<?php

namespace App\Models;

use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Anything a tenant sells. Faz 2 uses only type=service. */
class Offer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'type', 'name', 'description', 'category', 'image_path', 'price_minor', 'compare_at_price_minor',
        'currency', 'duration_minutes', 'buffer_minutes', 'location_mode', 'payment_mode', 'deposit_minor',
        'is_active', 'sort',
    ];

    protected $attributes = [
        'type' => 'service', 'buffer_minutes' => 0, 'payment_mode' => 'unpaid', 'is_active' => true, 'sort' => 0,
    ];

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
            'is_active' => 'boolean',
            'sort' => 'integer',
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

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isBookableService(): bool
    {
        return $this->type === OfferType::Service && $this->is_active && $this->duration_minutes > 0;
    }
}
