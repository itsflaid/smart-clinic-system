<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Makassar'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function sourceDoctor(): Doctor
{
    $doctor = Doctor::factory()->create(['is_active' => true]);

    foreach ([1, 2] as $day) {
        $doctor->schedules()->create([
            'day_of_week' => $day,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
        ]);
    }

    return $doctor;
}

function sourcePayload(Doctor $doctor, ?array $extra = []): array
{
    return array_merge([
        'doctor_id' => $doctor->id,
        'slot_start' => CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar')->toIso8601String(),
        'reason' => 'Kontrol',
    ], $extra);
}

it('menandai janji yang dibuat pasien sendiri sebagai via pasien', function (): void {
    $patient = Patient::factory()->create();
    $doctor = sourceDoctor();

    Sanctum::actingAs($patient->user);
    $this->postJson('/api/v1/appointments', sourcePayload($doctor))->assertCreated();

    Sanctum::actingAs(User::factory()->receptionist()->create());
    $this->getJson('/api/v1/appointments')
        ->assertOk()
        ->assertJsonPath('data.0.booked_by_role', 'patient');
});

it('menandai janji yang dibuat resepsionis sebagai via resepsionis', function (): void {
    $patient = Patient::factory()->create();
    $doctor = sourceDoctor();
    $receptionist = User::factory()->receptionist()->create();

    Sanctum::actingAs($receptionist);
    $this->postJson('/api/v1/appointments', sourcePayload($doctor, ['patient_id' => $patient->id]))
        ->assertCreated();

    $this->getJson('/api/v1/appointments')
        ->assertOk()
        ->assertJsonPath('data.0.booked_by_role', 'receptionist');
});

it('menyertakan booked_by_role pada daftar milik pasien tanpa bocor data user', function (): void {
    $patient = Patient::factory()->create();
    $doctor = sourceDoctor();

    Sanctum::actingAs($patient->user);
    $this->postJson('/api/v1/appointments', sourcePayload($doctor))->assertCreated();

    $response = $this->getJson('/api/v1/appointments')
        ->assertOk()
        ->assertJsonPath('data.0.booked_by_role', 'patient');

    $item = $response->json('data.0');
    expect(array_keys($item))->toEqualCanonicalizing([
        'id',
        'doctor_id',
        'patient_id',
        'booked_by',
        'booked_by_role',
        'slot_start',
        'slot_end',
        'status',
        'reason',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'doctor',
        'patient',
    ]);
    expect($item)->not->toHaveKey('bookedBy');
});

it('memuat booked_by_role pada detail appointment', function (): void {
    $patient = Patient::factory()->create();
    $doctor = sourceDoctor();

    Sanctum::actingAs($patient->user);
    $id = $this->postJson('/api/v1/appointments', sourcePayload($doctor))
        ->assertCreated()
        ->json('data.id');

    $this->getJson("/api/v1/appointments/{$id}")
        ->assertOk()
        ->assertJsonPath('data.booked_by_role', 'patient');
});
