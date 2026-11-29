<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSchedulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'schedules' => ['present', 'array'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * Aturan tambahan: selaras grid 30 menit dan tidak overlap per hari (FR-12).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $schedules = $this->input('schedules');

                if (! is_array($schedules)) {
                    return;
                }

                $grid = (int) config('clinic.slot_minutes');
                /** @var array<int, list<array{index: int, start: int, end: int}>> $byDay */
                $byDay = [];

                foreach ($schedules as $index => $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $day = $row['day_of_week'] ?? null;
                    $start = $row['start_time'] ?? null;
                    $end = $row['end_time'] ?? null;

                    if (! is_numeric($day) || ! is_string($start) || ! is_string($end)) {
                        continue;
                    }

                    if ($validator->errors()->has("schedules.{$index}.start_time")
                        || $validator->errors()->has("schedules.{$index}.end_time")) {
                        continue;
                    }

                    $startMinutes = $this->toMinutes($start);
                    $endMinutes = $this->toMinutes($end);

                    if ($startMinutes % $grid !== 0 || $endMinutes % $grid !== 0) {
                        $validator->errors()->add(
                            "schedules.{$index}.start_time",
                            'Jam harus selaras dengan grid '.$grid.' menit (:00 atau :30).',
                        );

                        continue;
                    }

                    if ($endMinutes <= $startMinutes) {
                        $validator->errors()->add(
                            "schedules.{$index}.end_time",
                            'Jam selesai harus setelah jam mulai.',
                        );

                        continue;
                    }

                    $byDay[(int) $day][] = [
                        'index' => (int) $index,
                        'start' => $startMinutes,
                        'end' => $endMinutes,
                    ];
                }

                foreach ($byDay as $blocks) {
                    usort($blocks, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

                    for ($i = 1; $i < count($blocks); $i++) {
                        if ($blocks[$i]['start'] < $blocks[$i - 1]['end']) {
                            $validator->errors()->add(
                                "schedules.{$blocks[$i]['index']}.start_time",
                                'Jadwal bertabrakan dengan blok lain pada hari yang sama.',
                            );
                        }
                    }
                }
            },
        ];
    }

    private function toMinutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }
}
