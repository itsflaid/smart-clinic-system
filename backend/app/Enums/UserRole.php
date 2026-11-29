<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Peran pengguna. Dokter bukan akun login (REQUIREMENTS.md §2).
 */
enum UserRole: string
{
    case Patient = 'patient';
    case Receptionist = 'receptionist';
}
