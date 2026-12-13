<?php

declare(strict_types=1);

use App\Models\Appointment;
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

function bookingDoctor(bool $active = true): Doctor
{
    $doctor = Doctor::factory()->create(['is_active' => $active]);

    foreach ([1, 2] as $day) {
        $doctor->schedules()->create([
            'day_of_week' => $day,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
        ]);
    }

    return $doctor;
}

function bookingPayload(Doctor $doctor, ?CarbonImmutable $slot = null, ?array $extra = []): array
{
    return array_merge([
        'doctor_id' => $doctor->id,
        'slot_start' => ($slot ?? CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar'))->toIso8601String(),
        'reason' => 'Konsultasi rutin',
    ], $extra);
}

it('membuat booking dan menurunkan patient_id dari token', function () {
    $patient = Patient::factory()->create();
    $other = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($patient->user);

    $this->postJson('/api/v1/appointments', bookingPayload($doctor, null, [
        'patient_id' => $other->id, // harus diabaikan
    ]))
        ->assertCreated()
        ->assertJsonPath('data.patient_id', $patient->id)
        ->assertJsonPath('data.status', 'BOOKED');

    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseHas('appointments', [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'status' => 'BOOKED',
    ]);
});

it('menolak slot yang sudah diambil pasien lain (AC-01)', function () {
    $first = Patient::factory()->create();
    $second = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($first->user);
    $this->postJson('/api/v1/appointments', bookingPayload($doctor))->assertCreated();

    Sanctum::actingAs($second->user);
    $this->postJson('/api/v1/appointments', bookingPayload($doctor))
        ->assertConflict()
        ->assertJsonPath('code', 'SLOT_TAKEN');

    expect(Appointment::query()->active()->where('doctor_id', $doctor->id)->count())->toBe(1);
});

it('menolak satu pasien di dua dokter pada jam sama (AC-02)', function () {
    $patient = Patient::factory()->create();
    $firstDoctor = bookingDoctor();
    $secondDoctor = bookingDoctor();

    Sanctum::actingAs($patient->user);

    $this->postJson('/api/v1/appointments', bookingPayload($firstDoctor))->assertCreated();
    $this->postJson('/api/v1/appointments', bookingPayload($secondDoctor))
        ->assertConflict()
        ->assertJsonPath('code', 'PATIENT_OVERLAP');

    $this->assertDatabaseCount('appointments', 1);
});

it('mengizinkan slot dipesan ulang setelah dibatalkan (AC-03)', function () {
    $first = Patient::factory()->create();
    $second = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($first->user);
    $this->postJson('/api/v1/appointments', bookingPayload($doctor))->assertCreated();

    Appointment::query()->first()->forceFill(['status' => 'CANCELLED'])->save();

    Sanctum::actingAs($second->user);
    $this->postJson('/api/v1/appointments', bookingPayload($doctor))->assertCreated();

    expect(Appointment::query()->active()->where('doctor_id', $doctor->id)->count())->toBe(1)
        ->and(Appointment::count())->toBe(2);
});

it('mengembalikan 200 untuk booking yang sama dua kali (AC-04)', function () {
    $patient = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($patient->user);

    $first = $this->postJson('/api/v1/appointments', bookingPayload($doctor));
    $second = $this->postJson('/api/v1/appointments', bookingPayload($doctor));

    $first->assertCreated();
    $second->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

    $this->assertDatabaseCount('appointments', 1);
});

it('mengembalikan kode spesifik untuk slot tidak valid (AC-06)', function () {
    $patient = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($patient->user);

    $cases = [
        ['slot' => '2026-11-30T00:00:00+00:00', 'code' => 'SLOT_IN_PAST'],
        ['slot' => CarbonImmutable::parse('2026-12-07 08:15:00', 'Asia/Makassar')->toIso8601String(), 'code' => 'SLOT_INVALID'],
        ['slot' => CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Makassar')->toIso8601String(), 'code' => 'SLOT_INVALID'],
        ['slot' => CarbonImmutable::parse('2027-01-05 08:00:00', 'Asia/Makassar')->toIso8601String(), 'code' => 'SLOT_TOO_FAR'],
    ];

    foreach ($cases as $case) {
        $this->postJson('/api/v1/appointments', bookingPayload($doctor, null, [
            'slot_start' => $case['slot'],
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('code', $case['code']);
    }

    $inactiveDoctor = bookingDoctor(false);
    $this->postJson('/api/v1/appointments', bookingPayload($inactiveDoctor))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SLOT_INVALID');

    $this->assertDatabaseCount('appointments', 0);
});

it('mengembalikan SLOT_TOO_SOON ketika kurang dari 60 menit', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 07:30:00', 'Asia/Makassar'));

    $patient = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs($patient->user);

    $this->postJson('/api/v1/appointments', bookingPayload($doctor))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SLOT_TOO_SOON');
});

it('menolak waktu yang sama walau dikirim dengan offset berbeda', function () {
    $doctor = bookingDoctor();

    Sanctum::actingAs(Patient::factory()->create()->user);
    $this->postJson('/api/v1/appointments', bookingPayload($doctor, null, [
        'slot_start' => '2026-12-07T08:00:00+08:00',
    ]))->assertCreated();

    foreach (['2026-12-07T00:00:00Z', '2026-12-07T09:00:00+09:00'] as $sameMoment) {
        Sanctum::actingAs(Patient::factory()->create()->user);
        $this->postJson('/api/v1/appointments', bookingPayload($doctor, null, [
            'slot_start' => $sameMoment,
        ]))
            ->assertConflict()
            ->assertJsonPath('code', 'SLOT_TAKEN');
    }

    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseHas('appointments', ['slot_start' => '2026-12-07 00:00:00']);
});

it('mewajibkan patient_id untuk resepsionis', function () {
    $patient = Patient::factory()->create();
    $doctor = bookingDoctor();

    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->postJson('/api/v1/appointments', bookingPayload($doctor))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors('patient_id');

    $this->postJson('/api/v1/appointments', bookingPayload($doctor, null, [
        'patient_id' => $patient->id,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.patient_id', $patient->id);
});
