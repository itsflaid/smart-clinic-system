<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    /**
     * @return Collection<int, Doctor>
     */
    public function list(User $actor, ?string $specialization): Collection
    {
        return Doctor::query()
            ->when($actor->role !== UserRole::Receptionist, fn ($query) => $query->where('is_active', true))
            ->when($specialization !== null && $specialization !== '', function ($query) use ($specialization): void {
                $query->where('specialization', $specialization);
            })
            ->with(['schedules' => fn ($query) => $query->orderBy('day_of_week')->orderBy('start_time')])
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): Doctor
    {
        return Doctor::query()
            ->with(['schedules' => fn ($query) => $query->orderBy('day_of_week')->orderBy('start_time')])
            ->findOrFail($id);
    }

    /**
     * @param  array{name: string, specialization: string, is_active?: bool}  $data
     */
    public function create(array $data): Doctor
    {
        // Nilai default DB (is_active) baru terbaca setelah refresh.
        return Doctor::create($data)->refresh();
    }

    /**
     * @param  array{name?: string, specialization?: string, is_active?: bool}  $data
     */
    public function update(Doctor $doctor, array $data): Doctor
    {
        $doctor->update($data);

        return $this->find($doctor->id);
    }

    /**
     * Mengganti seluruh jadwal mingguan secara atomik (FR-12).
     *
     * @param  list<array{day_of_week: int, start_time: string, end_time: string}>  $schedules
     */
    public function replaceSchedules(Doctor $doctor, array $schedules): Doctor
    {
        DB::transaction(function () use ($doctor, $schedules): void {
            $doctor->schedules()->delete();
            $doctor->schedules()->createMany($schedules);
        });

        return $this->find($doctor->id);
    }
}
