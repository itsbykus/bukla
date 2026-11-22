<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Enums\LocationMode;
use App\Models\Appointment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Appointment> Caller supplies staff/offer/customer ids and times. */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        return [
            'status' => AppointmentStatus::Confirmed,
            'location' => LocationMode::InPerson,
            'price_minor' => 40000,
            'currency' => 'TRY',
        ];
    }
}
