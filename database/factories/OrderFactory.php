<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> Caller supplies offer_id and customer_id (and appointment_id). ₺450 at 8%. */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'amount_minor' => 45000,
            'total_minor' => 45000,
            'currency' => 'TRY',
            'commission_bps' => 800,
            'commission_minor' => 3600,
            'to_tenant_minor' => 41400,
            'provider' => 'fake',
            'consent_version' => 'test',
            'consent_text' => 'Mesafeli satış sözleşmesi (test)',
            'consented_at' => now(),
            'consent_ip' => '127.0.0.1',
        ];
    }
}
