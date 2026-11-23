<?php

namespace Database\Factories;

use App\Models\CustomerMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CustomerMessage> Pass customer_id. */
class CustomerMessageFactory extends Factory
{
    protected $model = CustomerMessage::class;

    public function definition(): array
    {
        return ['kind' => 'confirmation', 'channel' => 'tenant', 'status' => 'sent', 'sent_at' => now()];
    }
}
