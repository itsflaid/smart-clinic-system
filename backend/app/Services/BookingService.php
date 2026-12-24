<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\PatientOverlapException;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Support\DbErrors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Inti 30%: insert langsung, jaminan dari unique index DB, 1062 ditangkap
 * di LUAR transaksi (ARCHITECTURE.md §7).
 */
class BookingService
{
    public function __construct(private readonly SlotService $slots) {}

    /**
     * @return array{0: Appointment, 1: bool} appointment + created (true = 201)
     */
    public function bookFor(
        User $actor,
        int $doctorId,
        ?int $patientId,
        CarbonImmutable $slotStart,
        ?string $reason,
    ): array {
        // FR-30: patient_id pasien SELALU dari token, nilai body diabaikan.
        $patient = $actor->role === UserRole::Receptionist
            ? Patient::findOrFail($patientId ?? 0)
            : $actor->patient;

        if (! $patient instanceof Patient) {
            throw new AuthorizationException('Profil pasien tidak ditemukan.');
        }

        return $this->book($patient, Doctor::findOrFail($doctorId), $slotStart, $actor, $reason);
    }

    /**
     * Pindah jadwal dengan satu UPDATE bersyarat: unique index yang sama dengan
     * booking menjaga bentrok, dan slot lama bebas pada perintah yang sama.
     */
    public function reschedule(User $actor, Appointment $appointment, int $doctorId, CarbonImmutable $slotStart): Appointment
    {
        Gate::forUser($actor)->authorize('reschedule', $appointment);

        $slotStart = $slotStart->utc();
        $unchanged = $appointment->status === AppointmentStatus::Booked
            && $appointment->doctor_id === $doctorId
            && $appointment->slot_start->equalTo($slotStart);

        if (! $unchanged) {
            $this->slots->assertBookable(Doctor::findOrFail($doctorId), $slotStart);

            try {
                $affected = Appointment::query()
                    ->whereKey($appointment->id)
                    ->where('status', AppointmentStatus::Booked->value)
                    ->update([
                        'doctor_id' => $doctorId,
                        'slot_start' => $slotStart,
                        'slot_end' => $slotStart->addMinutes((int) config('clinic.slot_minutes')),
                    ]);
            } catch (QueryException $e) {
                if (! DbErrors::isDuplicateKey($e)) {
                    throw $e;
                }

                throw DbErrors::violates($e, 'appointments_patient_slot_active_unique')
                    ? new PatientOverlapException
                    : new SlotTakenException;
            }

            if ($affected === 0) {
                throw new InvalidStateTransitionException;
            }
        }

        return $appointment->refresh()->load(['doctor', 'patient', 'bookedBy']);
    }

    /**
     * @return array{0: Appointment, 1: bool} appointment + created (true = 201)
     */
    public function book(
        Patient $patient,
        Doctor $doctor,
        CarbonImmutable $slotStart,
        User $actor,
        ?string $reason,
    ): array {
        // Unique index membandingkan DATETIME mentah, jadi semua offset harus UTC dulu.
        $slotStart = $slotStart->utc();

        // Pra-validasi tanpa lock; bukan jaminan integritas.
        $this->slots->assertBookable($doctor, $slotStart);

        try {
            $appointment = DB::transaction(fn (): Appointment => Appointment::create([
                'doctor_id' => $doctor->id,
                'patient_id' => $patient->id,
                'booked_by' => $actor->id,
                'slot_start' => $slotStart,
                'slot_end' => $slotStart->addMinutes((int) config('clinic.slot_minutes')),
                'status' => AppointmentStatus::Booked,
                'reason' => $reason,
            ]), attempts: 3); // retry hanya untuk deadlock

            return [$appointment, true];
        } catch (QueryException $e) {
            // Di luar transaksi: baca data yang sudah ter-commit.
            if (! DbErrors::isDuplicateKey($e)) {
                throw $e;
            }

            $existing = Appointment::active()
                ->where('doctor_id', $doctor->id)
                ->where('slot_start', $slotStart)
                ->first();

            if ($existing?->patient_id === $patient->id) {
                return [$existing, false]; // idempotent (FR-33)
            }

            if (DbErrors::violates($e, 'appointments_patient_slot_active_unique')) {
                throw new PatientOverlapException;
            }

            throw new SlotTakenException;
        }
    }
}
