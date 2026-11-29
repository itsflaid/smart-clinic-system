<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('menurunkan nomor RM dari id pasien (BR-05)', function () {
    $patient = Patient::factory()->create();

    expect($patient->fresh()->medical_record_no)
        ->toMatch('/^RM-\d{6}$/')
        ->toBe('RM-'.str_pad((string) $patient->id, 6, '0', STR_PAD_LEFT));
});

it('mengaitkan user, pasien, dan appointment lewat relasi', function () {
    $appointment = Appointment::factory()->create();

    expect($appointment->patient)->toBeInstanceOf(Patient::class)
        ->and($appointment->doctor)->toBeInstanceOf(Doctor::class)
        ->and($appointment->patient->user)->toBeInstanceOf(User::class)
        ->and($appointment->patient->user->role)->toBe(UserRole::Patient);
});

it('meng-cast status dokter menjadi boolean', function () {
    expect(Doctor::factory()->create()->is_active)->toBeTrue()
        ->and(Doctor::factory()->inactive()->create()->is_active)->toBeFalse();
});

it('mencegah penghapusan user yang masih punya profil pasien', function () {
    $user = User::factory()->create();
    Patient::factory()->for($user)->create();

    expect(fn () => DB::table('users')->where('id', $user->id)->delete())
        ->toThrow(QueryException::class);
});

it('menjaga relasi 1:1 appointment dengan rekam medis', function () {
    $record = MedicalRecord::factory()->create();

    expect($record->appointment)->toBeInstanceOf(Appointment::class)
        ->and($record->appointment->medicalRecord->id)->toBe($record->id);

    expect(fn () => MedicalRecord::factory()->create([
        'appointment_id' => $record->appointment_id,
        'patient_id' => $record->patient_id,
    ]))->toThrow(QueryException::class);
});
