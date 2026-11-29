<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReceptionistSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'resepsionis@clinic.test'],
            [
                'name' => 'Resepsionis Demo',
                'password' => 'password',
                'role' => UserRole::Receptionist,
            ],
        );
    }
}
