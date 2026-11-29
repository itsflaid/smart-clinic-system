<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function recordPatient(): Patient
{
    return Patient::factory()->create([
        'full_name' => 'Pasien Rekam',
        'phone' => '081299998888',
    ]);
}

function recordAppointment(Patient $patient, AppointmentStatus $status = AppointmentStatus::Completed): Appointment
{
    // Setiap pemanggilan memakai slot berbeda agar tidak menabrak unique index
    // (patient_id, slot_start, is_active); tes ini menguji rekam medis, bukan BR-01.
    static $sequence = 0;
    $slot = now()->addDays(3)->startOfDay()->addMinutes(9 * 60 + $sequence++ * 30);

    return Appointment::factory()->create([
        'doctor_id' => Doctor::factory()->create()->id,
        'patient_id' => $patient->id,
        'booked_by' => $patient->user_id,
        'slot_start' => $slot,
        'slot_end' => $slot->addMinutes(30),
        'status' => $status,
    ]);
}

function recordPayload(): array
{
    return [
        'complaint' => 'Demam sejak dua hari lalu',
        'diagnosis' => 'Demam tifoid',
        'treatment' => 'Antibiotik dan istirahat',
        'notes' => 'Kontrol tiga hari lagi',
    ];
}

it('resepsionis mencari pasien berdasarkan nama, nomor RM, dan telepon (FR-50)', function () {
    $patient = recordPatient();
    Patient::factory()->create(['full_name' => 'Pasien Lain']);

    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->getJson('/api/v1/patients')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/patients?q=Rekam')
        ->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/patients?q='.$patient->medical_record_no)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $patient->id);
    $this->getJson('/api/v1/patients?q=081299998888')
        ->assertOk()->assertJsonCount(1, 'data');
});

it('pasien tidak bisa mengakses daftar pasien', function () {
    Sanctum::actingAs(recordPatient()->user);

    $this->getJson('/api/v1/patients')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('resepsionis mendaftarkan pasien walk-in tanpa akun login', function () {
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $response = $this->postJson('/api/v1/patients', [
        'full_name' => 'Pasien Walk In',
        'birth_date' => '1990-01-01',
        'gender' => 'P',
        'phone' => '081233334444',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.full_name', 'Pasien Walk In')
        ->assertJsonPath('data.medical_record_no', 'RM-'.str_pad(
            (string) Patient::where('full_name', 'Pasien Walk In')->value('id'),
            6,
            '0',
            STR_PAD_LEFT,
        ));

    expect(Patient::where('full_name', 'Pasien Walk In')->value('user_id'))->toBeNull();

    $this->postJson('/api/v1/patients', ['full_name' => 'Tanpa Data'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors(['birth_date', 'gender', 'phone']);
});

it('endpoint patients/me mengembalikan profil pasien yang login (AC-07)', function () {
    $patient = recordPatient();

    Sanctum::actingAs($patient->user);
    $this->getJson('/api/v1/patients/me')
        ->assertOk()
        ->assertJsonPath('data.id', $patient->id)
        ->assertJsonPath('data.medical_record_no', $patient->medical_record_no);

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson('/api/v1/patients/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('pasien hanya melihat dan mengubah profilnya sendiri', function () {
    $mine = recordPatient();
    $other = recordPatient();

    Sanctum::actingAs($mine->user);
    // Sesuai kontrak: pasien memakai /patients/me, bukan /patients/{id}.
    $this->getJson('/api/v1/patients/me')
        ->assertOk()->assertJsonPath('data.id', $mine->id);

    $this->putJson('/api/v1/patients/me', ['phone' => '081111112222'])
        ->assertOk()->assertJsonPath('data.phone', '081111112222');

    $this->getJson("/api/v1/patients/{$other->id}")
        ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    $this->putJson("/api/v1/patients/{$other->id}", ['phone' => '081000000000'])
        ->assertForbidden();
});

it('hanya resepsionis yang boleh mengisi rekam medis, dan hanya untuk appointment selesai (FR-51)', function () {
    $patient = recordPatient();
    $completed = recordAppointment($patient);
    $booked = recordAppointment($patient, AppointmentStatus::Booked);

    Sanctum::actingAs($patient->user);
    $this->putJson("/api/v1/appointments/{$completed->id}/medical-record", recordPayload())
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $receptionist = User::factory()->receptionist()->create();
    Sanctum::actingAs($receptionist);

    $this->putJson("/api/v1/appointments/{$booked->id}/medical-record", recordPayload())
        ->assertConflict()
        ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');

    $this->putJson("/api/v1/appointments/{$completed->id}/medical-record", recordPayload())
        ->assertOk()
        ->assertJsonPath('data.complaint', 'Demam sejak dua hari lalu')
        ->assertJsonPath('data.recorded_by', $receptionist->id);

    // Upsert: mengubah, bukan menambah baris baru (1:1).
    $this->putJson("/api/v1/appointments/{$completed->id}/medical-record", [
        'complaint' => 'Keluhan berubah',
        'diagnosis' => 'Diagnosis final',
        'treatment' => 'Rawat jalan',
    ])->assertOk()->assertJsonPath('data.complaint', 'Keluhan berubah');

    expect(MedicalRecord::where('appointment_id', $completed->id)->count())->toBe(1);
});

it('membaca rekam medis hanya untuk pemilik atau resepsionis (FR-52/AC-07)', function () {
    $owner = recordPatient();
    $other = recordPatient();
    $appointment = recordAppointment($owner);
    $record = MedicalRecord::factory()->create([
        'appointment_id' => $appointment->id,
        'patient_id' => $owner->id,
    ]);

    Sanctum::actingAs($owner->user);
    $this->getJson("/api/v1/appointments/{$appointment->id}/medical-record")
        ->assertOk()
        ->assertJsonPath('data.id', $record->id)
        ->assertJsonPath('data.patient.id', $owner->id);

    Sanctum::actingAs($other->user);
    $this->getJson("/api/v1/appointments/{$appointment->id}/medical-record")
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson("/api/v1/appointments/{$appointment->id}/medical-record")->assertOk();

    $emptyAppointment = recordAppointment($owner);
    $this->getJson("/api/v1/appointments/{$emptyAppointment->id}/medical-record")
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});

it('riwayat rekam medis per pasien terpisah dan terotorisasi', function () {
    $owner = recordPatient();
    $other = recordPatient();
    $record = MedicalRecord::factory()->create([
        'appointment_id' => recordAppointment($owner)->id,
        'patient_id' => $owner->id,
    ]);
    MedicalRecord::factory()->create([
        'appointment_id' => recordAppointment($other)->id,
        'patient_id' => $other->id,
    ]);

    Sanctum::actingAs($owner->user);
    $this->getJson("/api/v1/patients/{$owner->id}/medical-records")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $record->id);

    Sanctum::actingAs($other->user);
    $this->getJson("/api/v1/patients/{$owner->id}/medical-records")
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson("/api/v1/patients/{$owner->id}/medical-records")
        ->assertOk()->assertJsonCount(1, 'data');
});
