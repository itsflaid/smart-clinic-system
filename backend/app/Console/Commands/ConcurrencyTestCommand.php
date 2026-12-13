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
use Illuminate\Support\Facades\DB;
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
                            {--host= : Host header untuk vhost Apache, default host dari APP_URL}
                            {--contrast : Demo kontras: lepas unique index sebentar, lalu pulihkan}';

    protected $description = 'Menembakkan booking serentak untuk membuktikan unique index database';

    private const SLOT_HOUR = 9;

    /** @var array<string, list<string>> */
    private const UNIQUE_INDEXES = [
        'appointments_doctor_slot_active_unique' => ['doctor_id', 'slot_start', 'is_active'],
        'appointments_patient_slot_active_unique' => ['patient_id', 'slot_start', 'is_active'],
    ];

    /**
     * MySQL 5.7 menolak DROP INDEX yang dipakai FK. Dua FK ini dilepas
     * sementara bersama index unik, lalu dipulihkan di finally.
     *
     * @var array<string, array{column: string, table: string}>
     */
    private const FOREIGN_KEYS = [
        'appointments_doctor_id_foreign' => ['column' => 'doctor_id', 'table' => 'doctors'],
        'appointments_patient_id_foreign' => ['column' => 'patient_id', 'table' => 'patients'],
    ];

    /** @var list<int> dokter buatan command ini, dipakai untuk cleanup kontras */
    private array $demoDoctorIds = [];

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

        $run = function () use ($scenario, $requests, $baseUrl, $host): void {
            if ($scenario === 'a' || $scenario === 'both') {
                $this->runSlotRace($requests, $baseUrl, $host);
            }

            if ($scenario === 'b' || $scenario === 'both') {
                $this->runPatientRace($baseUrl, $host);
            }
        };

        if (! $this->option('contrast')) {
            $run();
            Doctor::whereIn('id', $this->demoDoctorIds)->update(['is_active' => false]);

            return self::SUCCESS;
        }

        $this->warn('KONTRAS: dua unique index appointments dilepas selama run ini.');
        $dropped = [];
        $foreignKeys = [];

        try {
            $this->dropForeignKeys($foreignKeys);
            $this->dropUniqueIndexes($dropped);
            $run();
        } finally {
            // Bersihkan duplikat dulu: ADD UNIQUE INDEX akan gagal bila ada
            // baris bentrok. Index dan FK harus kembali sebelum command selesai.
            $this->cleanupDemoAppointments();
            $this->restoreUniqueIndexes($dropped);
            $this->restoreForeignKeys($foreignKeys);
            Doctor::whereIn('id', $this->demoDoctorIds)->update(['is_active' => false]);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{column: string, table: string}>  $dropped
     */
    private function dropForeignKeys(array &$dropped): void
    {
        foreach (self::FOREIGN_KEYS as $name => $definition) {
            $exists = DB::select(
                'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                ['appointments', $name],
            );

            if ($exists === []) {
                continue;
            }

            DB::statement('ALTER TABLE appointments DROP FOREIGN KEY `'.$name.'`');
            $dropped[$name] = $definition;
            $this->comment("FK {$name} dilepas sementara.");
        }
    }

    /**
     * @param  array<string, array{column: string, table: string}>  $restored
     */
    private function restoreForeignKeys(array $restored): void
    {
        foreach ($restored as $name => $definition) {
            DB::statement(
                'ALTER TABLE appointments ADD CONSTRAINT `'.$name.'` FOREIGN KEY (`'.$definition['column'].'`)'
                .' REFERENCES `'.$definition['table'].'` (`id`)',
            );
            $this->info("FK {$name} dipulihkan.");
        }
    }

    /** @param list<string> $dropped diisi setelah tiap DROP berhasil */
    private function dropUniqueIndexes(array &$dropped): void
    {
        $rows = DB::select(
            "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appointments'
               AND NON_UNIQUE = 0 AND INDEX_NAME IN (?, ?)",
            array_keys(self::UNIQUE_INDEXES),
        );

        foreach ($rows as $row) {
            $name = (string) $row->INDEX_NAME;

            if (! array_key_exists($name, self::UNIQUE_INDEXES)) {
                continue;
            }

            DB::statement('ALTER TABLE appointments DROP INDEX `'.$name.'`');
            $dropped[] = $name;
            $this->comment("Index {$name} dilepas sementara.");
        }
    }

    /** @param list<string> $names */
    private function restoreUniqueIndexes(array $names): void
    {
        foreach ($names as $name) {
            $columns = implode(', ', array_map(
                static fn (string $column): string => '`'.$column.'`',
                self::UNIQUE_INDEXES[$name],
            ));

            DB::statement('ALTER TABLE appointments ADD UNIQUE INDEX `'.$name.'` ('.$columns.')');
            $this->info("Index {$name} dipulihkan.");
        }
    }

    private function cleanupDemoAppointments(): void
    {
        if ($this->demoDoctorIds === []) {
            return;
        }

        Appointment::whereIn('doctor_id', $this->demoDoctorIds)->delete();
        $this->comment('Appointment duplikat dari run kontras dibersihkan.');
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

        if ($this->option('contrast')) {
            $duplicates = Appointment::active()
                ->where('doctor_id', $doctor->id)
                ->where('slot_start', $slot->format('Y-m-d H:i:s'))
                ->count();
            $this->warn("TANPA unique index: {$duplicates} baris aktif pada satu slot (dengan index: 1).");
        }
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

        if ($this->option('contrast')) {
            $this->warn("TANPA unique index pasien: {$active} baris aktif untuk 1 pasien pada jam yang sama (dengan index: 1).");
        }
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

        $this->reportTiming($responses, $timings);

        return [$responses, $timings];
    }

    /**
     * @param  list<Response>  $responses
     * @param  array<int, array{sent: float, done: float}>  $timings
     */
    private function reportTiming(array $responses, array $timings): void
    {
        if ($timings === []) {
            return;
        }

        $events = [];

        foreach ($responses as $response) {
            $start = (float) $response->header('X-Trace-Start');
            $end = (float) $response->header('X-Trace-End');

            if ($start > 0 && $end > 0) {
                $events[] = [$start, 1];
                $events[] = [$end, -1];
            }
        }

        usort($events, static fn (array $a, array $b): int => $a <=> $b);

        $running = 0;
        $peak = 0;

        foreach ($events as [, $delta]) {
            $running += $delta;
            $peak = max($peak, $running);
        }

        $latencies = array_values(array_map(
            static fn (array $timing): float => ($timing['done'] - $timing['sent']) * 1000,
            $timings,
        ));
        sort($latencies);
        $p95 = $latencies[(int) ceil(0.95 * count($latencies)) - 1];
        $wall = max(array_column($timings, 'done')) - min(array_column($timings, 'sent'));

        $this->line("Puncak request diproses bersamaan di server: <info>{$peak}</info>");
        $this->line('Latensi p95: <info>'.round($p95, 1).' ms</info>');
        $this->line('Total waktu: <info>'.round($wall * 1000, 1).' ms</info>');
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

        $this->demoDoctorIds[] = $doctor->id;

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
