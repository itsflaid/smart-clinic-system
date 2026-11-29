<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalRecord>
 */
class MedicalRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'patient_id' => Patient::factory(),
            'complaint' => fake()->sentence(),
            'diagnosis' => fake()->sentence(),
            'treatment' => fake()->sentence(),
            'notes' => fake()->optional()->sentence(),
            'recorded_by' => User::factory()->receptionist(),
        ];
    }
}
