<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Bukti konkurensi AC-01/AC-02. WAJIB dijalankan against API yang diserve
 * Apache Laragon: php artisan serve memproses satu request per proses.
 */
class ConcurrencyTestCommand extends Command
{
    protected $signature = 'clinic:concurrency-test
                            {--requests=50 : Jumlah request pada skenario A}
                            {--scenario=both : Pilih a, b, atau both}
                            {--url=http://127.0.0.1/api/v1 : Base URL API (tanpa trailing slash)}
                            {--host= : Host header untuk vhost Apache, default host dari APP_URL}';

    protected $description = 'Menembakkan booking serentak untuk membuktikan unique index database';

    private const SLOT_HOUR = 9;

    public function handle(): int
    {
        $baseUrl = rtrim((string) $this->option('url'), '/');
        $host = (string) ($this->option('host') ?: parse_url((string) config('app.url'), PHP_URL_HOST));
        $scenario = strtolower((string) $this->option('scenario'));
        $requests = max(2, (int) $this->option('requests'));

        if (! in_array($scenario, ['a', 'b', 'both'], true)) {
            $this->error('Pilihan scenario harus a, b, atau both.');

            return self::FAILURE;
        }

        $this->info('API: '.$baseUrl.' (Host: '.$host.')');
        $this->comment('Pastikan API di-serve via Apache Laragon, BUKAN php artisan serve.');

        if ($scenario === 'a' || $scenario === 'both') {
            $this->runSlotRace($requests, $baseUrl, $host);
        }

        if ($scenario === 'b' || $scenario === 'both') {
            $this->runPatientRace($baseUrl, $host);
        }

        return self::SUCCESS;
    }

    /** AC-01: N pasien berbeda, satu dokter, satu slot. */
    private function runSlotRace(int $requests, string $baseUrl, string $host): void
    {
        $slot = $this->nextSlot();
        $doctor = $this->makeDoctor('Race A');
        $jobs = $this->makePatients($requests, 'A')
            ->map(fn (array $patient): array => [
                'token' => $patient['token'],
                'doctor_id' => $doctor->id,
            ])
            ->all();

        $this->newLine();
        $this->info("=== SKENARIO A: {$requests} pasien, 1 dokter, slot {$slot->toIso8601String()} ===");

        [$responses, $timings] = $this->fire($jobs, $slot, $baseUrl, $host);
        $this->summarize($responses, $timings, $doctor, $slot);
    }

    /** AC-02: satu pasien, dua dokter, jam yang sama. */
    private function runPatientRace(string $baseUrl, string $host): void
    {
        $slot = $this->nextSlot();
        $firstDoctor = $this->makeDoctor('Race B1');
        $secondDoctor = $this->makeDoctor('Race B2');
        $patients = $this->makePatients(1, 'B');
        $token = $patients->first()['token'];

        $jobs = [
            ['token' => $token, 'doctor_id' => $firstDoctor->id],
            ['token' => $token, 'doctor_id' => $secondDoctor->id],
        ];

        $this->newLine();
        $this->info("=== SKENARIO B: 1 pasien, 2 dokter, slot {$slot->toIso8601String()} ===");

        [$responses, $timings] = $this->fire($jobs, $slot, $baseUrl, $host);

        $this->summarize($responses, $timings, $firstDoctor, $slot);

        $active = Appointment::active()
            ->whereIn('doctor_id', [$firstDoctor->id, $secondDoctor->id])
            ->where('slot_start', $slot->format('Y-m-d H:i:s'))
            ->count();

        $this->line("Baris aktif (kedua dokter): <info>{$active}</info>");
    }

    /**
     * @param  list<array{token: string, doctor_id: int}>  $jobs
     * @return array{0: list<Response>, 1: array<int, array{sent: float, done: float}>}
     */
    private function fire(array $jobs, CarbonImmutable $slot, string $baseUrl, string $host): array
    {
        /** @var array<int, array{sent: float, done: float}> $timings */
        $timings = [];

        /** @var list<Response> $responses */
        $responses = Http::pool(function (Pool $pool) use ($jobs, $slot, $baseUrl, $host, &$timings) {
            return collect($jobs)->map(function (array $job, int $index) use ($pool, $slot, $baseUrl, $host, &$timings) {
                $sent = microtime(true);

                return $pool->withHeaders(['Host' => $host])
                    ->withToken($job['token'])
                    ->post($baseUrl.'/appointments', [
                        'doctor_id' => $job['doctor_id'],
                        'slot_start' => $slot->toIso8601String(),
                        'reason' => 'Uji konkurensi',
                    ])
                    ->then(function (Response $response) use (&$timings, $index, $sent): Response {
                        $timings[$index] = ['sent' => $sent, 'done' => microtime(true)];

                        return $response;
                    });
            })->all();
        });

        return [$responses, $timings];
    }

    /**
     * @param  list<Response>  $responses
     * @param  array<int, array{sent: float, done: float}>  $timings
     * @return array{0: list<Response>, 1: array<int, array{sent: float, done: float}>}
     */
    private function summarize(array $responses, array $timings, Doctor $doctor, CarbonImmutable $slot): array
    {
        $counts = ['201' => 0, '200' => 0, '409' => 0, '422' => 0, '5xx' => 0, 'lain' => 0];
        $codes = [];
        $rows = [];

        foreach ($responses as $index => $response) {
            $status = $response->status();
            $bucket = match (true) {
                $status === 201 => '201',
                $status === 200 => '200',
                $status === 409 => '409',
                $status === 422 => '422',
                $status >= 500 => '5xx',
                default => 'lain',
            };
            $counts[$bucket]++;

            $code = (string) $response->json('code', '-');
            $codes[$code] = ($codes[$code] ?? 0) + 1;

            $latency = isset($timings[$index])
                ? round(($timings[$index]['done'] - $timings[$index]['sent']) * 1000, 1)
                : 0.0;

            $rows[] = [$index + 1, $status, $code, $latency.' ms'];
        }

        $this->table(['#', 'HTTP', 'code', 'waktu'], array_slice($rows, 0, 8));
        if (count($rows) > 8) {
            $this->line('... menampilkan 8 dari '.count($rows).' respons');
        }

        $this->line('Ringkasan: '
            ."201={$counts['201']}  200={$counts['200']}  409={$counts['409']}  "
            ."422={$counts['422']}  5xx={$counts['5xx']}  lain={$counts['lain']}");

        ksort($codes);
        foreach ($codes as $code => $total) {
            $this->line("  code {$code}: {$total}");
        }

        $active = Appointment::active()
            ->where('doctor_id', $doctor->id)
            ->where('slot_start', $slot->format('Y-m-d H:i:s'))
            ->count();
        $this->line("Baris aktif di DB untuk dokter ini: <info>{$active}</info>");

        $this->reportOverlap($timings);

        return [$responses, $timings];
    }

    /**
     * @param  array<int, array{sent: float, done: float}>  $timings
     */
    private function reportOverlap(array $timings): void
    {
        if ($timings === []) {
            return;
        }

        $overlapping = 0;
        $ids = array_keys($timings);

        foreach ($ids as $i) {
            foreach ($ids as $j) {
                if ($i >= $j) {
                    continue;
                }

                if ($timings[$i]['sent'] < $timings[$j]['done']
                    && $timings[$j]['sent'] < $timings[$i]['done']) {
                    $overlapping++;

                    break;
                }
            }
        }

        $firstSent = min(array_column($timings, 'sent'));
        $lastDone = max(array_column($timings, 'done'));
        $wallMs = round(($lastDone - $firstSent) * 1000, 1);

        $this->line("Waktu pengiriman saling tumpang tindih: <info>{$overlapping}/".count($timings).'</info> request');
        $this->line("Total waktu tempuh (paralel): <info>{$wallMs} ms</info>");
    }

    private function makeDoctor(string $label): Doctor
    {
        $doctor = Doctor::factory()->create([
            'name' => 'dr. '.$label.' '.uniqid(),
            'specialization' => 'Umum',
        ]);

        foreach (range(1, 7) as $day) {
            $doctor->schedules()->create([
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '10:00:00',
            ]);
        }

        return $doctor;
    }

    /**
     * @return Collection<int, array{token: string, patient_id: int}>
     */
    private function makePatients(int $count, string $label)
    {
        return User::factory()->count($count)->create()
            ->map(function (User $user, int $index) use ($label): array {
                $patient = Patient::factory()->for($user)->create([
                    'full_name' => 'Pasien Beban '.$label.' '.($index + 1),
                ]);

                return [
                    'token' => $user->createToken('concurrency')->plainTextToken,
                    'patient_id' => $patient->id,
                ];
            });
    }

    private function nextSlot(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('clinic.timezone'))
            ->addDays(3)
            ->startOfDay()
            ->addHours(self::SLOT_HOUR)
            ->utc();
    }
}
