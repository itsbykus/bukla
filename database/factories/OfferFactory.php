<?php

namespace Database\Factories;

use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Models\Offer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Offer> An unpaid, in-person 30-minute service. */
class OfferFactory extends Factory
{
    protected $model = Offer::class;

    public function definition(): array
    {
        return [
            'type' => OfferType::Service,
            'name' => fake()->randomElement(['Saç Kesimi', 'Sakal Tıraşı', 'İlk Görüşme', 'Kontrol Seansı']),
            'price_minor' => 40000,
            'currency' => 'TRY',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'location_mode' => LocationMode::InPerson,
            'payment_mode' => PaymentMode::Unpaid,
            'is_active' => true,
        ];
    }
}
