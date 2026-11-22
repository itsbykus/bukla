<?php

namespace Database\Seeders;

use App\Enums\Feature as F;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Spec §11 values (KDV dahil). Yearly = 10 × monthly (2 months free).
 * Editable later from the superadmin panel; re-seeding updates them.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $base = [F::WhatsappNotifications, F::SessionPackages, F::DigitalProducts, F::UnpaidBookings];
        $standard = [...$base, F::Memberships, F::CustomDomain, F::RemoveBranding, F::PlatformWhatsappFallback];
        $pro = [...$standard, F::OwnPaymentProvider, F::AiWhatsappBooking];

        $plans = [
            ['code' => 'baslangic', 'name' => ['tr' => 'Başlangıç', 'en' => 'Starter'], 'sort' => 1,
                'monthly_price_minor' => 0, 'yearly_price_minor' => 0, 'commission_bps' => 800,
                'own_provider_commission_bps' => null, 'staff_limit' => 1,
                'platform_whatsapp_monthly_limit' => null, 'features' => $base],
            ['code' => 'standart', 'name' => ['tr' => 'Standart', 'en' => 'Standard'], 'sort' => 2,
                'monthly_price_minor' => 29900, 'yearly_price_minor' => 299000, 'commission_bps' => 500,
                'own_provider_commission_bps' => null, 'staff_limit' => 5,
                'platform_whatsapp_monthly_limit' => 300, 'features' => $standard],
            ['code' => 'profesyonel', 'name' => ['tr' => 'Profesyonel', 'en' => 'Professional'], 'sort' => 3,
                'monthly_price_minor' => 79900, 'yearly_price_minor' => 799000, 'commission_bps' => 300,
                'own_provider_commission_bps' => 0, 'staff_limit' => null,
                'platform_whatsapp_monthly_limit' => 1000, 'features' => $pro],
        ];

        foreach ($plans as $plan) {
            $plan['features'] = array_map(fn (F $f) => $f->value, $plan['features']);
            Plan::updateOrCreate(['code' => $plan['code']], $plan + ['currency' => 'TRY']);
        }
    }
}
