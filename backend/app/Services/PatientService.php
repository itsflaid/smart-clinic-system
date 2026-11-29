<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Data pasien (FR-50). Nomor RM tetap dihasilkan oleh hook model Patient.
 * Endpoint DELETE sengaja tidak disediakan: kontrak API ARCHITECTURE.md §6
 * hanya menetapkan list/create/read/update, dan data pasien dipertahankan
 * karena FK appointment/Rekam medis bersifat restrictOnDelete.
 */
class PatientService
{
    /** @return Collection<int, Patient> */
    public function list(?string $search): Collection
    {
        $term = trim((string) $search);

        return Patient::query()
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->where('full_name', 'like', '%'.$term.'%')
                        ->orWhere('medical_record_no', 'like', '%'.$term.'%')
                        ->orWhere('phone', 'like', '%'.$term.'%');
                });
            })
            ->orderBy('full_name')
            ->get();
    }

    public function find(User $actor, int $id): Patient
    {
        $patient = Patient::findOrFail($id);
        Gate::forUser($actor)->authorize('view', $patient);

        return $patient;
    }

    public function me(User $actor): Patient
    {
        $patient = $actor->patient;

        if (! $patient instanceof Patient) {
            Gate::forUser($actor)->authorize('view', new Patient);
        }

        return $patient;
    }

    /**
     * Pasien mengubah profilnya sendiri lewat /patients/me. `patient_id`
     * tidak pernah diterima dari body, melainkan dari token.
     *
     * @param  array{full_name?: string, birth_date?: string, gender?: string, phone?: string, address?: string|null}  $data
     */
    public function updateMe(User $actor, array $data): Patient
    {
        $patient = $this->me($actor);
        $patient->update($data);

        return $patient->refresh();
    }

    /**
     * Pasien walk-in tidak memiliki akun login (A4).
     *
     * @param  array{full_name: string, birth_date: string, gender: string, phone: string, address?: string|null}  $data
     */
    public function createWalkIn(array $data): Patient
    {
        return Patient::create(array_merge($data, ['user_id' => null]));
    }

    /**
     * @param  array{full_name?: string, birth_date?: string, gender?: string, phone?: string, address?: string|null}  $data
     */
    public function update(User $actor, Patient $patient, array $data): Patient
    {
        Gate::forUser($actor)->authorize('update', $patient);

        $patient->update($data);

        return $patient->refresh();
    }
}
