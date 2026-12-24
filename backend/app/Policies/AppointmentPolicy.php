<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    /** Pasien hanya melihat miliknya; resepsionis melihat semua (FR-03). */
    public function view(User $user, Appointment $appointment): bool
    {
        return $user->role === UserRole::Receptionist
            || $appointment->patient->user_id === $user->id;
    }

    /** Batas waktu 2 jam untuk pasien ditegakkan di AppointmentService (BR-04). */
    public function cancel(User $user, Appointment $appointment): bool
    {
        return $this->view($user, $appointment);
    }

    public function reschedule(User $user, Appointment $appointment): bool
    {
        return $user->role === UserRole::Receptionist;
    }

    public function complete(User $user, Appointment $appointment): bool
    {
        return $user->role === UserRole::Receptionist;
    }

    public function noShow(User $user, Appointment $appointment): bool
    {
        return $user->role === UserRole::Receptionist;
    }
}
