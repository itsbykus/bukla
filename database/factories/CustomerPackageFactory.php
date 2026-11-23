<?php

namespace Database\Factories;

use App\Models\CustomerPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CustomerPackage> Pass customer_id, offer_id and order_id. */
class CustomerPackageFactory extends Factory
{
    protected $model = CustomerPackage::class;

    public function definition(): array
    {
        return ['sessions_total' => 5, 'sessions_used' => 0, 'expires_at' => now()->addDays(90)];
    }
}
