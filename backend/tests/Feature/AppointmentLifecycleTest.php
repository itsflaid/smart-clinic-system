<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Services\AppointmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Makassar'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function lifecycleSlot(): CarbonImmutable
{
    // Database menyimpan UTC; helper harus mengubah WITA ke UTC sebelum
    // dipakai factory/test request, seperti yang dilakukan BookingService.
    return CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar')->utc();
}

function lifecycleDoctor(): Doctor
{
    $doctor = Doctor::factory()->create(['specialization' => 'Umum']);
    $doctor->schedules()->create([
        'day_of_week' => 1,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);

    return $doctor;
}

function lifecycleAppointment(?Patient $patient = null, ?Doctor $doctor = null): Appointment
{
    $patient ??= Patient::factory()->create();
    $doctor ??= lifecycleDoctor();
    $slot = lifecycleSlot();

    return Appointment::factory()->create([
        'doctor_id' => $doctor->id,
        'patient_id' => $patient->id,
        'booked_by' => $patient->user_id,
        'slot_start' => $slot,
        'slot_end' => $slot->addMinutes(30),
        'status' => AppointmentStatus::Booked,
    ]);
}

it('memisahkan daftar appointment pasien dan resepsionis (FR-44)', function () {
    $mine = Patient::factory()->create();
    $other = Patient::factory()->create();
    $firstDoctor = lifecycleDoctor();
    $secondDoctor = lifecycleDoctor();

    lifecycleAppointment($mine, $firstDoctor);
    lifecycleAppointment($other, $secondDoctor);

    Sanctum::actingAs($mine->user);
    $this->getJson('/api/v1/appointments')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.patient_id', $mine->id)
        ->assertJsonPath('data.0.doctor.id', $firstDoctor->id);

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson('/api/v1/appointments')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('mendukung filter tanggal, dokter, status, dan pasien untuk resepsionis', function () {
    $patient = Patient::factory()->create();
    $doctor = lifecycleDoctor();
    $appointment = lifecycleAppointment($patient, $doctor);

    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->getJson('/api/v1/appointments?date=2026-12-07')
        ->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/appointments?date=2026-12-08')
        ->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/appointments?doctor_id='.$doctor->id.'&status=BOOKED&patient_id='.$patient->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $appointment->id);
    $this->getJson('/api/v1/appointments?status=COMPLETED')
        ->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/appointments?status=ASAL')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors('status');
});

it('membatasi detail appointment hanya untuk pemilik atau resepsionis (AC-07)', function () {
    $owner = Patient::factory()->create();
    $other = Patient::factory()->create();
    $appointment = lifecycleAppointment($owner);

    Sanctum::actingAs($owner->user);
    $this->getJson("/api/v1/appointments/{$appointment->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $appointment->id)
        ->assertJsonPath('data.patient.medical_record_no', $owner->medical_record_no);

    Sanctum::actingAs($other->user);
    $this->getJson("/api/v1/appointments/{$appointment->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson("/api/v1/appointments/{$appointment->id}")->assertOk();
    $this->getJson('/api/v1/appointments/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});

it('mengizinkan pasien membatalkan sebelum batas 2 jam dan membebaskan slot (FR-41)', function () {
    $patient = Patient::factory()->create();
    $doctor = lifecycleDoctor();
    $appointment = lifecycleAppointment($patient, $doctor);

    Sanctum::actingAs($patient->user);

    $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel", [
        'cancel_reason' => 'Tidak bisa hadir',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED')
        ->assertJsonPath('data.cancel_reason', 'Tidak bisa hadir')
        ->assertJsonPath('data.cancelled_by', $patient->user_id);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);

    // Slot sudah terbebas: unique index tidak lagi memblokir pasien lain.
    $other = Patient::factory()->create();
    Sanctum::actingAs($other->user);

    $this->postJson('/api/v1/appointments', [
        'doctor_id' => $doctor->id,
        'slot_start' => lifecycleSlot()->toIso8601String(),
    ])->assertCreated();
});

it('menolak pembatalan pasien setelah batas 2 jam, bukan resepsionis (BR-04)', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 06:30:00', 'Asia/Makassar'));

    $patient = Patient::factory()->create();
    $appointment = lifecycleAppointment($patient);

    Sanctum::actingAs($patient->user);
    $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANCEL_WINDOW_PASSED');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Booked);

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel", [
        'cancel_reason' => 'Klinik tutup',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED');
});

it('hanya resepsionis yang bisa menandai selesai (FR-42)', function () {
    $patient = Patient::factory()->create();
    $appointment = lifecycleAppointment($patient);

    Sanctum::actingAs($patient->user);
    $this->patchJson("/api/v1/appointments/{$appointment->id}/complete")
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->patchJson("/api/v1/appointments/{$appointment->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'COMPLETED');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);
});

it('no-show hanya setelah slot_start dan hanya oleh resepsionis (FR-42)', function () {
    $appointment = lifecycleAppointment();
    $receptionist = User::factory()->receptionist()->create();

    Sanctum::actingAs($receptionist);
    $this->patchJson("/api/v1/appointments/{$appointment->id}/no-show")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors('slot_start');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:30:00', 'Asia/Makassar'));

    $this->patchJson("/api/v1/appointments/{$appointment->id}/no-show")
        ->assertOk()
        ->assertJsonPath('data.status', 'NO_SHOW');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('AC-05: cancel dan complete bersamaan hanya satu yang menang', function () {
    $patient = Patient::factory()->create();
    $appointment = lifecycleAppointment($patient);
    $receptionist = User::factory()->receptionist()->create();

    Sanctum::actingAs($patient->user);
    $cancel = $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel");

    Sanctum::actingAs($receptionist);
    $complete = $this->patchJson("/api/v1/appointments/{$appointment->id}/complete");

    expect([$cancel->status(), $complete->status()])->toBe([200, 409]);
    $cancel->assertJsonPath('data.status', 'CANCELLED');
    $complete->assertJsonPath('code', 'INVALID_STATE_TRANSITION');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('AC-05: urutan terbalik tetap menghasilkan satu pemenang', function () {
    $appointment = lifecycleAppointment();
    $service = app(AppointmentService::class);
    $receptionist = User::factory()->receptionist()->create();

    $service->complete($receptionist, $appointment);

    try {
        $service->cancel($receptionist, $appointment, 'Terlambat');
        $this->fail('Transisi kedua seharusnya ditolak.');
    } catch (InvalidStateTransitionException $e) {
        expect($e->errorCode())->toBe('INVALID_STATE_TRANSITION')
            ->and($e->httpStatus())->toBe(409);
    }

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($appointment->fresh()->cancelled_at)->toBeNull();
});

it('status akhir tidak bisa berubah lagi', function () {
    $appointment = lifecycleAppointment();
    $receptionist = User::factory()->receptionist()->create();

    // No-show baru relevan setelah slot_start; uji ini fokus pada status akhir.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:30:00', 'Asia/Makassar'));

    Sanctum::actingAs($receptionist);
    $this->patchJson("/api/v1/appointments/{$appointment->id}/complete")->assertOk();
    $this->patchJson("/api/v1/appointments/{$appointment->id}/no-show")
        ->assertConflict()
        ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel")
        ->assertConflict()
        ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);
});

it('menandai apakah janji sudah punya rekam medis', function () {
    $appointment = lifecycleAppointment();
    $receptionist = User::factory()->receptionist()->create();
    Sanctum::actingAs($receptionist);

    $this->getJson('/api/v1/appointments')->assertJsonPath('data.0.has_medical_record', false);

    MedicalRecord::factory()->create([
        'appointment_id' => $appointment->id,
        'patient_id' => $appointment->patient_id,
        'recorded_by' => $receptionist->id,
    ]);

    $this->getJson("/api/v1/appointments/{$appointment->id}")->assertJsonPath('data.has_medical_record', true);
});

it('memfilter rentang tanggal klinik secara inklusif untuk laporan', function () {
    lifecycleAppointment(); // 7 Des 2026 08:00 WITA
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->getJson('/api/v1/appointments?from=2026-12-07&to=2026-12-07')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/appointments?from=2026-12-01&to=2026-12-06')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/appointments?from=2026-12-08&to=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/appointments?from=2026-12-01')->assertUnprocessable();
});

it('menjadwal ulang dan membebaskan slot lama', function () {
    $doctor = lifecycleDoctor();
    $appointment = lifecycleAppointment(doctor: $doctor);
    $next = lifecycleSlot()->addHour();
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
        'doctor_id' => $doctor->id,
        'slot_start' => $next->toIso8601String(),
    ])->assertOk()->assertJsonPath('data.id', $appointment->id);

    expect($appointment->refresh()->slot_start->equalTo($next))->toBeTrue();
    lifecycleAppointment(doctor: $doctor); // slot lama bisa dipakai lagi
});

it('menolak jadwal ulang ke slot terisi atau bentrok pasien tanpa mengubah janji', function () {
    $doctor = lifecycleDoctor();
    $other = lifecycleDoctor();
    $taken = lifecycleAppointment(doctor: $doctor);
    $patient = Patient::factory()->create();
    $moving = lifecycleAppointment($patient, $other);
    $later = lifecycleSlot()->addHour();
    Appointment::factory()->create([
        'doctor_id' => $doctor->id,
        'patient_id' => $patient->id,
        'booked_by' => $patient->user_id,
        'slot_start' => $later,
        'slot_end' => $later->addMinutes(30),
        'status' => AppointmentStatus::Booked,
    ]);
    Sanctum::actingAs(User::factory()->receptionist()->create());
    $url = "/api/v1/appointments/{$moving->id}/reschedule";

    $this->patchJson($url, ['doctor_id' => $doctor->id, 'slot_start' => $taken->slot_start->toIso8601String()])
        ->assertConflict()->assertJsonPath('code', 'SLOT_TAKEN');
    $this->patchJson($url, ['doctor_id' => $other->id, 'slot_start' => $later->toIso8601String()])
        ->assertConflict()->assertJsonPath('code', 'PATIENT_OVERLAP');

    expect($moving->refresh()->doctor_id)->toBe($other->id)
        ->and($moving->slot_start->equalTo(lifecycleSlot()))->toBeTrue();
});

it('hanya resepsionis yang boleh menjadwal ulang, dan hanya janji yang masih dipesan', function () {
    $doctor = lifecycleDoctor();
    $patient = Patient::factory()->create();
    $appointment = lifecycleAppointment($patient, $doctor);
    $body = ['doctor_id' => $doctor->id, 'slot_start' => lifecycleSlot()->addHour()->toIso8601String()];
    $url = "/api/v1/appointments/{$appointment->id}/reschedule";

    Sanctum::actingAs($patient->user);
    $this->patchJson($url, $body)->assertForbidden();

    $appointment->update(['status' => AppointmentStatus::Completed]);
    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->patchJson($url, $body)->assertConflict()->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
});
