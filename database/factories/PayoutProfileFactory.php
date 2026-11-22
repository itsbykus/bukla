<?php

namespace Database\Factories;

use App\Enums\SubMerchantType;
use App\Models\PayoutProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PayoutProfile> A personal profile with valid test TCKN and IBAN, not registered yet. */
class PayoutProfileFactory extends Factory
{
    protected $model = PayoutProfile::class;

    public function definition(): array
    {
        return [
            'type' => SubMerchantType::Personal,
            'contact_name' => 'Ayşe',
            'contact_surname' => 'Yılmaz',
            'email' => 'ayse@example.com',
            'gsm_number' => '+905321234567',
            'address' => 'Moda Cad. 1, Kadıköy, İstanbul',
            'iban' => 'TR330006100519786457841326',
            'identity_number' => '10000000146',
        ];
    }

    /** Registered with the provider and able to take payments. */
    public function active(): static
    {
        return $this->afterMaking(function (PayoutProfile $p) {
            $p->forceFill(['status' => 'active', 'provider_key' => 'sm-'.fake()->uuid(), 'registered_at' => now()]);
        });
    }
}
