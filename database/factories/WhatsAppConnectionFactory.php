<?php

namespace Database\Factories;

use App\Models\WhatsAppConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WhatsAppConnection> A connected number with every template approved. */
class WhatsAppConnectionFactory extends Factory
{
    protected $model = WhatsAppConnection::class;

    public function definition(): array
    {
        return [
            'waba_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'phone_number_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'display_phone' => '+90 532 111 22 33',
            'access_token' => 'tenant-token',
            'status' => 'connected',
            'templates' => collect(config('whatsapp.templates'))->except('otp')->mapWithKeys(fn ($t) => [$t['name'].':tr' => 'APPROVED'])->all(),
            'connected_at' => now(),
        ];
    }
}
