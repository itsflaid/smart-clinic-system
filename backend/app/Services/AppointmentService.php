<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Exceptions\CancelWindowPassedException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Siklus hidup appointment (FR-40..FR-44). Semua perubahan status memakai
 * UPDATE … WHERE status='BOOKED' lalu memeriksa affected rows: dua transisi
 * bersamaan tidak boleh sama-sama menang (AC-05).
 */
class AppointmentService
{
    /**
     * @param  array{date?: string|null, from?: string|null, to?: string|null, doctor_id?: int|null, status?: string|null, patient_id?: int|null}  $filters
     * @return Collection<int, Appointment>
     */
    public function list(User $actor, array $filters = []): Collection
    {
        $query = Appointment::query()
            ->with(['doctor', 'patient', 'bookedBy'])
            ->withExists('medicalRecord')
            ->orderBy('slot_start')
            ->orderBy('id');

        if ($actor->role !== UserRole::Receptionist) {
            // Pasien hanya melihat miliknya, filter resepsionis diabaikan.
            return $query->where('patient_id', $actor->patient?->id ?? 0)->get();
        }

        if (! empty($filters['date'])) {
            $start = $this->clinicDayStart((string) $filters['date']);

            $query->where('slot_start', '>=', $start)
                ->where('slot_start', '<', $start->addDay());
        }

        if (! empty($filters['from']) && ! empty($filters['to'])) {
            $query->where('slot_start', '>=', $this->clinicDayStart((string) $filters['from']))
                ->where('slot_start', '<', $this->clinicDayStart((string) $filters['to'])->addDay());
        }

        if (! empty($filters['doctor_id'])) {
            $query->where('doctor_id', (int) $filters['doctor_id']);
        }

        if (! empty($filters['patient_id'])) {
            $query->where('patient_id', (int) $filters['patient_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        return $query->get();
    }

    /** Awal hari menurut zona klinik, dalam UTC seperti yang tersimpan. */
    private function clinicDayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, (string) config('clinic.timezone'))
            ->startOfDay()
            ->utc();
    }

    public function find(User $actor, int $id): Appointment
    {
        $appointment = Appointment::with(['doctor', 'patient', 'bookedBy'])
            ->withExists('medicalRecord')
            ->findOrFail($id);
        Gate::forUser($actor)->authorize('view', $appointment);

        return $appointment;
    }

    public function cancel(User $actor, Appointment $appointment, ?string $reason): Appointment
    {
        Gate::forUser($actor)->authorize('cancel', $appointment);

        if ($actor->role !== UserRole::Receptionist) {
            $deadline = $appointment->slot_start->subHours((int) config('clinic.cancel_cutoff_hours'));

            if (CarbonImmutable::now()->greaterThan($deadline)) {
                throw new CancelWindowPassedException;
            }
        }

        return $this->transition($appointment, AppointmentStatus::Booked, AppointmentStatus::Cancelled, [
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancel_reason' => $reason,
        ]);
    }

    public function complete(User $actor, Appointment $appointment): Appointment
    {
        Gate::forUser($actor)->authorize('complete', $appointment);

        return $this->transition($appointment, AppointmentStatus::Booked, AppointmentStatus::Completed);
    }

    public function noShow(User $actor, Appointment $appointment): Appointment
    {
        Gate::forUser($actor)->authorize('noShow', $appointment);

        if (CarbonImmutable::now()->lessThan($appointment->slot_start)) {
            throw ValidationException::withMessages([
                'slot_start' => 'No-show hanya dapat ditandai setelah jadwal appointment.',
            ]);
        }

        return $this->transition($appointment, AppointmentStatus::Booked, AppointmentStatus::NoShow);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transition(
        Appointment $appointment,
        AppointmentStatus $from,
        AppointmentStatus $to,
        array $extra = [],
    ): Appointment {
        $affected = Appointment::query()
            ->whereKey($appointment->id)
            ->where('status', $from->value)
            ->update(array_merge(['status' => $to->value], $extra));

        if ($affected === 0) {
            throw new InvalidStateTransitionException;
        }

        return $appointment->refresh()->loadMissing(['doctor', 'patient', 'bookedBy']);
    }
}
