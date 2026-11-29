<?php

declare(strict_types=1);

use App\Exceptions\SlotInPastException;
use App\Exceptions\SlotInvalidException;
use App\Exceptions\SlotTooFarException;
use App\Exceptions\SlotTooSoonException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Services\SlotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Makassar'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function slotService(): SlotService
{
    return app(SlotService::class);
}

function doctorWithSchedules(array $schedules = [], bool $active = true): Doctor
{
    $doctor = Doctor::factory()->create(['is_active' => $active]);

    foreach ($schedules as $schedule) {
        $doctor->schedules()->create($schedule);
    }

    return $doctor;
}

it('membagi blok jadwal menjadi grid 30 menit dan mengubah WITA ke UTC', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
        ['day_of_week' => 1, 'start_time' => '13:00:00', 'end_time' => '17:00:00'],
    ]);

    // 2026-12-07 adalah Senin; 08:00 WITA = 00:00 UTC.
    $slots = slotService()->forDate(
        $doctor,
        CarbonImmutable::parse('2026-12-07 00:00:00', 'Asia/Makassar'),
    );

    expect($slots)->toHaveCount(16)
        ->and($slots[0]['start'])->toBe('2026-12-07T00:00:00+00:00')
        ->and($slots[0]['end'])->toBe('2026-12-07T00:30:00+00:00')
        ->and($slots[8]['start'])->toBe('2026-12-07T05:00:00+00:00')
        ->and(collect($slots)->pluck('start'))->not->toContain('2026-12-07T04:00:00+00:00');
});

it('menandai slot terisi sebagai tidak tersedia', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
    ]);
    $start = CarbonImmutable::parse('2026-12-07T00:00:00+00:00');

    Appointment::factory()->create([
        'doctor_id' => $doctor->id,
        'slot_start' => $start,
        'slot_end' => $start->addMinutes(30),
    ]);

    $slots = slotService()->forDate(
        $doctor,
        CarbonImmutable::parse('2026-12-07 00:00:00', 'Asia/Makassar'),
    );

    expect($slots[0]['is_available'])->toBeFalse()
        ->and($slots[1]['is_available'])->toBeTrue();
});

it('menolak slot di luar grid atau jadwal (AC-06)', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
    ]);

    expect(fn () => slotService()->assertBookable(
        $doctor,
        CarbonImmutable::parse('2026-12-07 08:15:00', 'Asia/Makassar'),
    ))->toThrow(SlotInvalidException::class);

    expect(fn () => slotService()->assertBookable(
        $doctor,
        CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Makassar'),
    ))->toThrow(SlotInvalidException::class);
});

it('menolak slot dokter nonaktif (AC-06)', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
    ], false);

    expect(fn () => slotService()->assertBookable(
        $doctor,
        CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar'),
    ))->toThrow(SlotInvalidException::class);

    expect(slotService()->forDate(
        $doctor,
        CarbonImmutable::parse('2026-12-07 00:00:00', 'Asia/Makassar'),
    ))->toBe([]);
});

it('memilah slot lampau, terlalu cepat, dan terlalu jauh (AC-06)', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
        ['day_of_week' => 2, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
    ]);

    $slot = CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 07:30:00', 'Asia/Makassar'));
    expect(fn () => slotService()->assertBookable($doctor, $slot))->toThrow(SlotTooSoonException::class);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:30:00', 'Asia/Makassar'));
    expect(fn () => slotService()->assertBookable($doctor, $slot))->toThrow(SlotInPastException::class);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Makassar'));
    expect(fn () => slotService()->assertBookable(
        $doctor,
        CarbonImmutable::parse('2027-01-05 08:00:00', 'Asia/Makassar'),
    ))->toThrow(SlotTooFarException::class);
});

it('menerima slot yang memenuhi grid, jadwal, dan BR-03', function () {
    $doctor = doctorWithSchedules([
        ['day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '12:00:00'],
    ]);

    slotService()->assertBookable(
        $doctor,
        CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Makassar'),
    );

    expect(true)->toBeTrue();
});
