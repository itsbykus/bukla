<?php

namespace Database\Factories;

use App\Enums\Profession;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name, '-', 'tr').'-'.Str::lower(Str::random(4)),
            'profession' => Profession::Berber,
            'setup_completed_at' => now(), // pass null for a fresh sign-up (setup wizard)
        ];
    }
}
