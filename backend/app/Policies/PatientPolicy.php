<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function view(User $user, Patient $patient): bool
    {
        return $user->role === UserRole::Receptionist
            || $patient->user_id === $user->id;
    }

    public function update(User $user, Patient $patient): bool
    {
        return $this->view($user, $patient);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Receptionist;
    }

    public function delete(User $user, Patient $patient): bool
    {
        return $user->role === UserRole::Receptionist;
    }
}
