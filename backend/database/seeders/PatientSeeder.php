<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

class PatientSeeder extends Seeder
{
    public function run(): void
    {
        foreach (range(1, 20) as $i) {
            $number = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $name = 'Pasien Demo '.$number;

            $user = User::updateOrCreate(
                ['email' => "pasien{$number}@clinic.test"],
                ['name' => $name, 'password' => 'password', 'role' => UserRole::Patient],
            );

            Patient::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => $name,
                    'birth_date' => now()->subYears(20 + $i)->format('Y-m-d'),
                    'gender' => $i % 2 === 0 ? 'P' : 'L',
                    'phone' => '0812'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                    'address' => 'Jl. Demo No. '.$i.', Makassar',
                ],
            );
        }
    }
}
