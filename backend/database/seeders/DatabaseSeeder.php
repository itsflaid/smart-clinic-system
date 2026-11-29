<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Patient;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Data demo yang terdokumentasi di README.md:
     * - resepsionis@clinic.test / password
     * - pasien01@clinic.test .. pasien20@clinic.test / password
     *
     * Seeder dibuat idempoten agar aman dijalankan berulang saat demo.
     * Jangan memakai WithoutModelEvents: hook Patient mengisi nomor RM.
     */
    public function run(): void
    {
        $this->call(ReceptionistSeeder::class);
        $this->call(DoctorSeeder::class);
        $this->call(PatientSeeder::class);
    }
}
