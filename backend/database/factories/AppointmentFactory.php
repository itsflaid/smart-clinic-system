<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slotStart = now()->addDays(2)->startOfDay()->addHours(9);

        return [
            'doctor_id' => Doctor::factory(),
            'patient_id' => Patient::factory(),
            'booked_by' => User::factory()->patient(),
            'slot_start' => $slotStart,
            'slot_end' => $slotStart->copy()->addMinutes(config('clinic.slot_minutes')),
            'status' => AppointmentStatus::Booked,
            'reason' => fake()->optional()->sentence(),
        ];
    }
}
