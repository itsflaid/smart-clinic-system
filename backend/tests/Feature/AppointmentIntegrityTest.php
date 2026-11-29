<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Membuat appointment dengan slot tetap. Duplikat harus ditolak MySQL,
 * bukan oleh pengecekan aplikasi.
 */
function bookAt(Doctor $doctor, Patient $patient, CarbonImmutable $slotStart): Appointment
{
    return Appointment::factory()->create([
        'doctor_id' => $doctor->id,
        'patient_id' => $patient->id,
        'booked_by' => $patient->user_id,
        'slot_start' => $slotStart,
        'slot_end' => $slotStart->addMinutes(config('clinic.slot_minutes')),
        'status' => AppointmentStatus::Booked,
    ]);
}

function slotAt(): CarbonImmutable
{
    return CarbonImmutable::now()->addDays(2)->startOfDay()->addHours(9);
}

it('menolak dua appointment aktif pada dokter dan slot yang sama (BR-01)', function () {
    $doctor = Doctor::factory()->create();
    $slotStart = slotAt();

    bookAt($doctor, Patient::factory()->create(), $slotStart);

    try {
        bookAt($doctor, Patient::factory()->create(), $slotStart);
        $this->fail('Duplikat dokter+slot seharusnya ditolak unique index.');
    } catch (QueryException $e) {
        expect($e->getCode())->toBe('23000')
            ->and($e->getMessage())->toContain('appointments_doctor_slot_active_unique');
    }
});

it('menolak satu pasien memesan dua dokter pada jam yang sama (BR-02)', function () {
    $patient = Patient::factory()->create();
    $slotStart = slotAt();

    bookAt(Doctor::factory()->create(), $patient, $slotStart);

    try {
        bookAt(Doctor::factory()->create(), $patient, $slotStart);
        $this->fail('Overlap pasien seharusnya ditolak unique index.');
    } catch (QueryException $e) {
        expect($e->getCode())->toBe('23000')
            ->and($e->getMessage())->toContain('appointments_patient_slot_active_unique');
    }
});

it('membebaskan slot setelah appointment dibatalkan (AC-03)', function () {
    $doctor = Doctor::factory()->create();
    $slotStart = slotAt();

    $first = bookAt($doctor, Patient::factory()->create(), $slotStart);
    $first->forceFill([
        'status' => AppointmentStatus::Cancelled,
        'cancelled_at' => now(),
    ])->save();

    expect(DB::table('appointments')->where('id', $first->id)->value('is_active'))->toBeNull();

    $second = bookAt($doctor, Patient::factory()->create(), $slotStart);

    expect($second->exists)->toBeTrue()
        ->and($second->id)->not->toBe($first->id);
});

it('tidak mengizinkan is_active ditulis dari aplikasi', function () {
    expect((new Appointment)->isFillable('is_active'))->toBeFalse();
});

it('menyimpan status sebagai enum dan slot sebagai CarbonImmutable', function () {
    $appointment = bookAt(Doctor::factory()->create(), Patient::factory()->create(), slotAt());

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Booked)
        ->and($appointment->fresh()->slot_start)->toBeInstanceOf(CarbonImmutable::class);
});
