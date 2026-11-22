<?php

namespace App\Models;

use App\Enums\Profession;
use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }
}
