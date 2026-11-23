<?php

namespace Database\Factories;

use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Models\Offer;
use App\Tenancy\CurrentTenant;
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

    /** A ₺1.500 package of 5 sessions valid for 90 days (attach its services). */
    public function package(): static
    {
        return $this->state([
            'type' => OfferType::Package, 'name' => '5 Seans Paketi', 'price_minor' => 150000, 'payment_mode' => PaymentMode::Full,
            'session_count' => 5, 'validity_days' => 90, 'duration_minutes' => null, 'location_mode' => null,
        ]);
    }

    /** A ₺250 PDF in the current tenant's folder on the digital disk. */
    public function digital(): static
    {
        return $this->state(fn () => [
            'type' => OfferType::Digital, 'name' => 'Beslenme Rehberi', 'price_minor' => 25000, 'payment_mode' => PaymentMode::Full,
            'file_path' => 'digital/'.app(CurrentTenant::class)->id().'/rehber.pdf', 'file_name' => 'Beslenme Rehberi.pdf',
            'duration_minutes' => null, 'location_mode' => null,
        ]);
    }
}
