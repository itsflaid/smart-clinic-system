<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\DoctorSchedule;
use Illuminate\Database\Seeder;

class DoctorSeeder extends Seeder
{
    /**
     * Lima dokter dengan jadwal Senin–Sabtu dan blok istirahat 12:00–13:00.
     *
     * @var list<array{name: string, specialization: string}>
     */
    private const DOCTORS = [
        ['name' => 'dr. Sari Wulandari', 'specialization' => 'Umum'],
        ['name' => 'dr. Budi Santoso', 'specialization' => 'Gigi'],
        ['name' => 'dr. Maya Putri', 'specialization' => 'Anak'],
        ['name' => 'dr. Andi Pratama', 'specialization' => 'Penyakit Dalam'],
        ['name' => 'dr. Rina Kartika', 'specialization' => 'Kandungan'],
    ];

    public function run(): void
    {
        foreach (self::DOCTORS as $data) {
            $doctor = Doctor::firstOrCreate(
                ['name' => $data['name']],
                ['specialization' => $data['specialization'], 'is_active' => true],
            );

            // Ganti jadwal agar seeder idempoten.
            DoctorSchedule::where('doctor_id', $doctor->id)->delete();

            foreach (range(1, 6) as $day) {
                $doctor->schedules()->createMany([
                    ['day_of_week' => $day, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
                    ['day_of_week' => $day, 'start_time' => '13:00:00', 'end_time' => '17:00:00'],
                ]);
            }
        }
    }
}
