<?php

namespace App\Models;

use App\Enums\Feature;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'code', 'name', 'sort', 'monthly_price_minor', 'yearly_price_minor', 'currency',
        'commission_bps', 'own_provider_commission_bps', 'staff_limit',
        'platform_whatsapp_monthly_limit', 'features',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'features' => 'array',
            'sort' => 'integer',
            'monthly_price_minor' => 'integer',
            'yearly_price_minor' => 'integer',
            'commission_bps' => 'integer',
            'own_provider_commission_bps' => 'integer',
            'staff_limit' => 'integer',
            'platform_whatsapp_monthly_limit' => 'integer',
        ];
    }

    public function hasFeature(Feature $feature): bool
    {
        return in_array($feature->value, $this->features ?? [], true);
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name[config('app.fallback_locale')] ?? $this->code;
    }
}
