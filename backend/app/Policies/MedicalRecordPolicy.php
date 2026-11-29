<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\MedicalRecord;
use App\Models\User;

class MedicalRecordPolicy
{
    /** Pasien hanya membaca rekam medis miliknya (FR-52). */
    public function view(User $user, MedicalRecord $record): bool
    {
        return $user->role === UserRole::Receptionist
            || $record->patient->user_id === $user->id;
    }

    /** Rekam medis hanya ditulis resepsionis (FR-51). */
    public function upsert(User $user, MedicalRecord $record): bool
    {
        return $user->role === UserRole::Receptionist;
    }
}
