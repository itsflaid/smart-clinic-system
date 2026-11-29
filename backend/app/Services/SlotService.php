<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\SlotInPastException;
use App\Exceptions\SlotInvalidException;
use App\Exceptions\SlotTooFarException;
use App\Exceptions\SlotTooSoonException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use Carbon\CarbonImmutable;

/**
 * Satu-satunya tempat aturan grid/jadwal/waktu slot (ARCHITECTURE.md §8).
 * Hasil forDate() bersifat informatif; jaminan akhir tetap unique index DB.
 */
class SlotService
{
    /**
     * Seluruh slot pada satu hari (tanggal dalam zona waktu klinik).
     *
     * @return list<array{start: string, end: string, is_available: bool}>
     */
    public function forDate(Doctor $doctor, CarbonImmutable $date): array
    {
        $slotMinutes = $this->slotMinutes();
        $localDay = $date->startOfDay();

        if (! $doctor->is_active) {
            return [];
        }

        $schedules = $doctor->schedules()
            ->where('day_of_week', $localDay->dayOfWeekIso)
            ->orderBy('start_time')
            ->get();

        /** @var array<string, array{start: string, end: string, is_available: bool}> $slots */
        $slots = [];

        foreach ($schedules as $schedule) {
            $cursor = $this->atLocalTime($localDay, (string) $schedule->start_time);
            $blockEnd = $this->atLocalTime($localDay, (string) $schedule->end_time);

            while ($cursor->addMinutes($slotMinutes)->lessThanOrEqualTo($blockEnd)) {
                $startUtc = $cursor->utc();
                $slots[$startUtc->toIso8601String()] = [
                    'start' => $startUtc->toIso8601String(),
                    'end' => $startUtc->addMinutes($slotMinutes)->toIso8601String(),
                    'is_available' => $this->isWithinBookingRules($startUtc),
                ];

                $cursor = $cursor->addMinutes($slotMinutes);
            }
        }

        if ($slots === []) {
            return [];
        }

        foreach ($this->bookedStarts($doctor, array_keys($slots)) as $startIso) {
            if (isset($slots[$startIso])) {
                $slots[$startIso]['is_available'] = false;
            }
        }

        ksort($slots);

        return array_values($slots);
    }

    /**
     * Pra-validasi booking. Melempar DomainException dengan kode sesuai AC-06.
     */
    public function assertBookable(Doctor $doctor, CarbonImmutable $slotStart): void
    {
        $slotStart = $slotStart->utc();
        $local = $slotStart->setTimezone($this->timezone());
        $slotMinutes = $this->slotMinutes();

        if ($local->second !== 0 || $local->minute % $slotMinutes !== 0) {
            throw new SlotInvalidException('Slot harus berada pada grid 30 menit.');
        }

        if (! $doctor->is_active) {
            throw new SlotInvalidException('Dokter sedang tidak aktif sehingga tidak bisa dibooking.');
        }

        if (! $this->fitsSchedule($doctor, $local)) {
            throw new SlotInvalidException('Slot berada di luar jadwal dokter.');
        }

        $now = CarbonImmutable::now();

        if ($slotStart->lessThanOrEqualTo($now)) {
            throw new SlotInPastException;
        }

        if ($slotStart->lessThan($now->addMinutes($this->minLeadMinutes()))) {
            throw new SlotTooSoonException;
        }

        if ($slotStart->greaterThan($now->addDays($this->horizonDays()))) {
            throw new SlotTooFarException;
        }
    }

    private function fitsSchedule(Doctor $doctor, CarbonImmutable $localStart): bool
    {
        $slotMinutes = $this->slotMinutes();
        $startMinute = $localStart->hour * 60 + $localStart->minute;
        $endMinute = $startMinute + $slotMinutes;

        return $doctor->schedules()
            ->where('day_of_week', $localStart->dayOfWeekIso)
            ->get()
            ->contains(function (DoctorSchedule $schedule) use ($startMinute, $endMinute): bool {
                [$blockStart, $blockEnd] = $this->minutesRange((string) $schedule->start_time, (string) $schedule->end_time);

                return $startMinute >= $blockStart && $endMinute <= $blockEnd;
            });
    }

    private function isWithinBookingRules(CarbonImmutable $slotStartUtc): bool
    {
        $now = CarbonImmutable::now();

        return $slotStartUtc->greaterThanOrEqualTo($now->addMinutes($this->minLeadMinutes()))
            && $slotStartUtc->lessThanOrEqualTo($now->addDays($this->horizonDays()));
    }

    /**
     * Slot yang sudah dipesan (status aktif) pada daftar slot yang dihitung.
     *
     * @param  list<string>  $startIsoList
     * @return list<string>
     */
    private function bookedStarts(Doctor $doctor, array $startIsoList): array
    {
        $times = array_map(
            static fn (string $iso): string => CarbonImmutable::parse($iso)->utc()->format('Y-m-d H:i:s'),
            $startIsoList,
        );

        return Appointment::query()
            ->active()
            ->where('doctor_id', $doctor->id)
            ->whereIn('slot_start', $times)
            ->pluck('slot_start')
            ->map(static fn ($start): string => CarbonImmutable::parse($start)->utc()->toIso8601String())
            ->all();
    }

    private function atLocalTime(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return $day->setTimeFromTimeString($time);
    }

    /**
     * @return array{0: int, 1: int} menit sejak tengah malam
     */
    private function minutesRange(string $start, string $end): array
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $end));

        return [$startHour * 60 + $startMinute, $endHour * 60 + $endMinute];
    }

    private function timezone(): string
    {
        return (string) config('clinic.timezone');
    }

    private function slotMinutes(): int
    {
        return (int) config('clinic.slot_minutes');
    }

    private function minLeadMinutes(): int
    {
        return (int) config('clinic.min_lead_minutes');
    }

    private function horizonDays(): int
    {
        return (int) config('clinic.booking_horizon_days');
    }
}
