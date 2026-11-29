<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Rekam medis 1:1 dengan appointment (FR-51/FR-52).
 * Hanya appointment COMPLETED yang boleh dicatat, oleh resepsionis.
 */
class MedicalRecordService
{
    /**
     * @param  array{complaint: string, diagnosis: string, treatment: string, notes?: string|null}  $data
     */
    public function upsert(User $actor, Appointment $appointment, array $data): MedicalRecord
    {
        Gate::forUser($actor)->authorize('upsert', new MedicalRecord([
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
        ]));

        if ($appointment->status !== AppointmentStatus::Completed) {
            throw new InvalidStateTransitionException(
                'Rekam medis hanya bisa diisi untuk appointment yang sudah selesai.',
            );
        }

        $record = MedicalRecord::updateOrCreate(
            ['appointment_id' => $appointment->id],
            array_merge($data, [
                'patient_id' => $appointment->patient_id,
                'recorded_by' => $actor->id,
            ]),
        );

        return $record->load(['appointment', 'patient']);
    }

    public function forAppointment(User $actor, Appointment $appointment): MedicalRecord
    {
        $record = MedicalRecord::with(['appointment', 'patient'])
            ->where('appointment_id', $appointment->id)
            ->firstOrFail();

        Gate::forUser($actor)->authorize('view', $record);

        return $record;
    }

    /** @return Collection<int, MedicalRecord> */
    public function history(User $actor, Patient $patient): Collection
    {
        Gate::forUser($actor)->authorize('view', $patient);

        return MedicalRecord::with(['appointment.doctor', 'patient'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->get();
    }
}
