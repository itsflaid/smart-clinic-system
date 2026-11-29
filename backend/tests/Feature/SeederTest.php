<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('menyediakan akun demo dan data awal yang terdokumentasi', function () {
    $this->seed();

    expect(User::where('email', 'resepsionis@clinic.test')->value('role'))->toBe(UserRole::Receptionist)
        ->and(User::where('email', 'pasien01@clinic.test')->exists())->toBeTrue()
        ->and(User::where('email', 'pasien20@clinic.test')->exists())->toBeTrue()
        ->and(Doctor::count())->toBe(5)
        ->and(Patient::count())->toBe(20)
        ->and(DoctorSchedule::count())->toBe(60);

    // Setiap dokter punya blok istirahat 12:00–13:00, Senin–Sabtu.
    $schedules = DoctorSchedule::query()->orderBy('start_time')->get();

    expect($schedules->where('start_time', '08:00:00'))->toHaveCount(30)
        ->and($schedules->where('start_time', '13:00:00'))->toHaveCount(30)
        ->and($schedules->pluck('day_of_week')->unique()->sort()->values()->all())->toBe([1, 2, 3, 4, 5, 6]);
});

it('aman dijalankan berulang tanpa menggandakan data', function () {
    $this->seed();
    $this->seed();

    expect(User::count())->toBe(21)
        ->and(Patient::count())->toBe(20)
        ->and(Doctor::count())->toBe(5)
        ->and(DoctorSchedule::count())->toBe(60);
});
