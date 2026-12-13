<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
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

it('menampilkan hanya dokter aktif dan bisa difilter spesialisasi', function () {
    Doctor::factory()->create(['name' => 'dr. Aktif Umum', 'specialization' => 'Umum']);
    Doctor::factory()->create(['name' => 'dr. Aktif Gigi', 'specialization' => 'Gigi']);
    Doctor::factory()->inactive()->create(['name' => 'dr. Nonaktif', 'specialization' => 'Umum']);

    Sanctum::actingAs(Patient::factory()->create()->user);

    $this->getJson('/api/v1/doctors')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.2');

    $this->getJson('/api/v1/doctors?specialization=Gigi')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.specialization', 'Gigi');
});

it('menampilkan dokter nonaktif ke resepsionis agar bisa diaktifkan lagi', function () {
    Doctor::factory()->inactive()->create();
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->getJson('/api/v1/doctors')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_active', false);
});

it('menampilkan detail dokter beserta jadwalnya', function () {
    $doctor = Doctor::factory()->create(['specialization' => 'Anak']);
    $doctor->schedules()->create([
        'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00',
    ]);

    Sanctum::actingAs(Patient::factory()->create()->user);

    $this->getJson("/api/v1/doctors/{$doctor->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $doctor->id)
        ->assertJsonPath('data.schedules.0.start_time', '08:00')
        ->assertJsonPath('data.schedules.0.day_of_week', 1);
});

it('mengembalikan 404 seragam untuk dokter yang tidak ada', function () {
    Sanctum::actingAs(Patient::factory()->create()->user);

    $this->getJson('/api/v1/doctors/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});

it('hanya resepsionis yang boleh membuat dan mengubah dokter', function () {
    $payload = ['name' => 'dr. Baru', 'specialization' => 'Umum'];

    Sanctum::actingAs(Patient::factory()->create()->user);
    $this->postJson('/api/v1/doctors', $payload)
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->postJson('/api/v1/doctors', $payload)
        ->assertCreated()
        ->assertJsonPath('data.name', 'dr. Baru')
        ->assertJsonPath('data.is_active', true);
});

it('menonaktifkan dokter, bukan menghapusnya (BR-06)', function () {
    $doctor = Doctor::factory()->create();
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->putJson("/api/v1/doctors/{$doctor->id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'is_active' => false]);
});

it('mengganti jadwal mingguan secara valid', function () {
    $doctor = Doctor::factory()->create();
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->putJson("/api/v1/doctors/{$doctor->id}/schedules", [
        'schedules' => [
            ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['day_of_week' => 1, 'start_time' => '13:00', 'end_time' => '17:00'],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(2, 'data.schedules');

    $this->assertDatabaseCount('doctor_schedules', 2);
});

it('menolak jadwal yang overlap atau di luar grid 30 menit', function () {
    $doctor = Doctor::factory()->create();
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->putJson("/api/v1/doctors/{$doctor->id}/schedules", [
        'schedules' => [
            ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['day_of_week' => 1, 'start_time' => '11:30', 'end_time' => '15:00'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors([
            'schedules.1.start_time' => 'Jadwal bertabrakan dengan blok lain pada hari yang sama.',
        ]);

    $this->putJson("/api/v1/doctors/{$doctor->id}/schedules", [
        'schedules' => [
            ['day_of_week' => 1, 'start_time' => '08:15', 'end_time' => '12:00'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'schedules.0.start_time' => 'Jam harus selaras dengan grid 30 menit (:00 atau :30).',
        ]);

    $this->assertDatabaseCount('doctor_schedules', 0);
});

it('menyediakan endpoint slot dengan status ketersediaan (FR-20)', function () {
    $doctor = Doctor::factory()->create();
    $doctor->schedules()->create([
        'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00',
    ]);

    Sanctum::actingAs(Patient::factory()->create()->user);

    $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=2026-12-07")
        ->assertOk()
        ->assertJsonCount(8, 'data.slots')
        ->assertJsonPath('data.slots.0.start', '2026-12-07T00:00:00+00:00')
        ->assertJsonPath('data.slots.0.is_available', true);

    $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=07-12-2026")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});
