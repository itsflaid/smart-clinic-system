# ARCHITECTURE.md — Smart Clinic System

> Menjelaskan **bagaimana** sistem dibangun. Kebutuhan ada di `REQUIREMENTS.md`, aturan main ada di `RULES.md`.

## 1. Gambaran 3-Tier

```mermaid
flowchart LR
    subgraph T1["Tier 1: Klien (terpisah)"]
        V["Vue 3 SPA (Vite)\nPasien & Resepsionis"]
    end
    subgraph T2["Tier 2: Logika Bisnis"]
        L["Laravel REST API (MVC)\nController → Service → Model"]
    end
    subgraph T3["Tier 3: Data"]
        D[("MySQL 8 / InnoDB\nUnique index = penjaga integritas")]
    end
    V -- "HTTPS JSON + Bearer token" --> L
    L -- "Eloquent / transaksi pendek" --> D
```

**Gaya arsitektur:** *layered monolith* 3-tier (bukan microservices). Backend satu aplikasi dengan satu database, dipilih sengaja agar integritas booking cukup dijaga oleh satu transaksi ACID + unique index, tanpa transaksi terdistribusi.

| Tier | Tanggung jawab | Yang TIDAK boleh dilakukan |
|---|---|---|
| Klien (Vue) | UI/UX, validasi sisi klien, state, menampilkan error | Aturan bisnis, kepercayaan terhadap data sendiri |
| API (Laravel) | Routing, otorisasi, validasi, aturan bisnis, keamanan | Merender HTML (tidak ada Blade/Inertia/Livewire) |
| Database | Integritas, constraint, transaksi ACID | Mengandalkan aplikasi untuk mencegah duplikat |

## 2. Stack

Versi diverifikasi langsung dari registry npm, tag GitHub, dan dokumentasi resmi pada **28 Nov 2026**.

- **Backend:** Laravel **13** (skeleton resmi v13.11.0; `laravel/framework ^13.44`, rilis terbaru saat itu 13.44.1), **PHP ≥ 8.4.1** (didukung sampai 8.5), Sanctum `^4.5`, Pest `^4.7` + `pest-plugin-laravel ^4.1`, Laravel Pint.
  - Pest 5 sudah rilis tetapi mewajibkan PHPUnit 13; Pest 4 dipilih agar tetap memakai PHPUnit 12 yang sudah dipakai seluruh tes. Dependensi Symfony di lockfile sendiri menuntut PHP ≥ 8.4.1, jadi versi minimum proyek disamakan.
- **Database:** MySQL 8+ engine **InnoDB** (Laragon). Tes DB memakai MySQL `clinic_testing`, bukan SQLite (generated column + InnoDB).
- **Frontend:** Vue **3.5.46**, Vite **8.4**, TypeScript **6.0**, Pinia **4.1**, Vue Router **5.5**, Tailwind CSS **4.3**, axios 1.21, Vitest **5.1** (+ jsdom 31), ESLint 10 + Oxlint 1.95, Prettier 3.10, `@fontsource-variable/nunito`, `lucide-vue-next` 1.0. Dibuat dari `create-vue` 3.24 lalu seluruh dependensi dinaikkan ke versi terbaru yang kompatibel.
  - TypeScript 7.0 sudah rilis tetapi **belum dipakai**: `typescript-eslint` (8.74) baru mendukung TypeScript `< 6.1`. Naikkan setelah toolchain mendukung.
- **Lingkungan:** Laragon (Apache + MySQL) dengan **PHP 8.4.1 atau lebih baru** dipilih di Laragon; Node **≥ 22.22.2** (atau ≥ 24.15). Frontend dipasang dengan `npm ci` (lockfile disertakan; `npm install` polos di npm 10.9.x bisa gagal, lihat TASKS T-070).

## 3. Struktur Repo

```
clinic/
├── REQUIREMENTS.md  ARCHITECTURE.md  RULES.md  TASKS.md  AGENTS.md  PRD.md  DESIGN.md   # wajib di root
├── docs/                         # ASSIGNMENT.md, VERIFICATION.md, evidence/
├── backend/                      # Laravel (API only)
│   ├── app/
│   │   ├── Enums/                # UserRole, AppointmentStatus
│   │   ├── Exceptions/           # DomainException + SlotTaken, PatientOverlap, ...
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Middleware/       # EnsureRole, TraceRequestTiming
│   │   │   ├── Requests/         # FormRequest per endpoint tulis
│   │   │   └── Resources/        # API Resource (bentuk respons)
│   │   ├── Models/
│   │   ├── Policies/
│   │   ├── Services/             # Auth, Doctor, Patient, Slot, Booking, Appointment, MedicalRecord
│   │   └── Support/DbErrors.php  # deteksi duplicate key
│   ├── config/clinic.php
│   ├── database/{migrations,factories,seeders}
│   ├── routes/api.php
│   └── tests/{Unit,Feature}
└── frontend/                     # Vue SPA
    └── src/{api,stores,router,views/{patient,receptionist},components,composables,types,utils,__tests__}
```

## 4. Tier 3 — Database

```mermaid
erDiagram
    users ||--o| patients : "punya profil"
    patients ||--o{ appointments : "memesan"
    doctors ||--o{ appointments : "dilayani"
    doctors ||--o{ doctor_schedules : "punya"
    appointments ||--o| medical_records : "dicatat"
    users ||--o{ appointments : "booked_by"
    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "patient|receptionist"
    }
    patients {
        bigint id PK
        bigint user_id FK "nullable, unique"
        string medical_record_no UK
        string full_name
        date birth_date
        string gender
        string phone
        string address "nullable"
    }
    doctors {
        bigint id PK
        string name
        string specialization
        boolean is_active
    }
    doctor_schedules {
        bigint id PK
        bigint doctor_id FK
        tinyint day_of_week "ISO 1-7"
        time start_time
        time end_time
    }
    appointments {
        bigint id PK
        bigint doctor_id FK
        bigint patient_id FK
        bigint booked_by FK
        datetime slot_start "UTC"
        datetime slot_end "UTC"
        string status "BOOKED|COMPLETED|CANCELLED|NO_SHOW"
        string reason "nullable"
        tinyint is_active "STORED GENERATED, NULL jika CANCELLED"
        datetime cancelled_at "nullable"
        bigint cancelled_by FK "nullable"
        string cancel_reason "nullable"
    }
    medical_records {
        bigint id PK
        bigint appointment_id FK "unique"
        bigint patient_id FK
        text complaint
        text diagnosis
        text treatment
        text notes "nullable"
        bigint recorded_by FK
    }
```

### Constraint kunci (inti 30%)

```php
// migration appointments
$table->tinyInteger('is_active')->nullable()
      ->storedAs("IF(status = 'CANCELLED', NULL, 1)");   // NULL ≠ NULL di unique MySQL

$table->unique(['doctor_id', 'slot_start', 'is_active'], 'appointments_doctor_slot_active_unique');   // BR-01
$table->unique(['patient_id', 'slot_start', 'is_active'], 'appointments_patient_slot_active_unique'); // BR-02
```

Cara kerjanya: untuk booking aktif `is_active = 1`, jadi `(doctor, slot, 1)` harus unik. Saat `CANCELLED`, `is_active = NULL`, dan MySQL menganggap NULL berbeda satu sama lain, sehingga baris batal tidak memblokir booking ulang. MySQL tidak punya partial index, inilah penggantinya.

Catatan: `is_active` **bukan** `$fillable` dan tidak pernah ditulis dari aplikasi. Semua tabel InnoDB, FK `restrictOnDelete`.

## 5. Tier 2 — Layering Laravel

```
Request → Route → Middleware (auth:sanctum, role, throttle)
        → FormRequest (validasi) → Controller (tipis: panggil service, balikan Resource)
        → Service (aturan bisnis, transaksi) → Model/Eloquent → MySQL
```

- **Controller:** tidak ada logika bisnis, tidak ada query langsung.
- **Service:** `SlotService` (hitung dan validasi slot), `BookingService` (booking), `AppointmentService` (cancel/complete/no-show).
- **Policy:** `AppointmentPolicy`, `PatientPolicy`, `MedicalRecordPolicy` untuk otorisasi level objek.
- **Exception domain:** `DomainException` (abstract; punya `httpStatus` dan `errorCode`) di-render menjadi JSON seragam oleh handler pusat.

## 6. Kontrak API (`/api/v1`)

### Format respons

```jsonc
// sukses
{ "data": { ... }, "meta": { ... } }

// error (selalu bentuk ini)
{ "message": "Slot 10:00 sudah diambil. Silakan pilih slot lain.",
  "code": "SLOT_TAKEN",
  "errors": { "field": ["..."] } }   // errors hanya untuk 422
```

### Kode error

| HTTP | `code` | Arti |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Token tidak ada/tidak valid |
| 403 | `FORBIDDEN` | Role/objek tidak berhak |
| 404 | `NOT_FOUND` | Resource tidak ada |
| 409 | `SLOT_TAKEN` | Slot sudah diambil |
| 409 | `PATIENT_OVERLAP` | Pasien sudah punya booking di jam itu |
| 409 | `INVALID_STATE_TRANSITION` | Status sudah berubah |
| 422 | `VALIDATION_ERROR` | Input tidak valid |
| 422 | `SLOT_INVALID` | Di luar grid/jadwal/dokter nonaktif |
| 422 | `SLOT_IN_PAST` / `SLOT_TOO_SOON` / `SLOT_TOO_FAR` | Melanggar BR-03 |
| 422 | `CANCEL_WINDOW_PASSED` | Melanggar BR-04 |
| 429 | `TOO_MANY_REQUESTS` | Rate limit |
| 500 | `SERVER_ERROR` | Generik, tanpa detail internal |

### Endpoint

| Method | Path | Role | Keterangan |
|---|---|---|---|
| POST | `/auth/register` | publik | Registrasi pasien |
| POST | `/auth/login` | publik | 5/menit per email+IP, 30/menit per IP |
| POST | `/auth/logout` | auth | Cabut token |
| GET | `/auth/me` | auth | User + profil |
| GET | `/doctors` | auth | Filter `specialization`; pasien hanya dokter aktif, resepsionis termasuk nonaktif |
| GET | `/doctors/{id}` | auth | Detail + jadwal |
| GET | `/doctors/{id}/slots?date=YYYY-MM-DD` | auth | Slot + `is_available` |
| POST/PUT | `/doctors`, `/doctors/{id}` | receptionist | CRUD (nonaktifkan, bukan hapus) |
| PUT | `/doctors/{id}/schedules` | receptionist | Ganti jadwal mingguan |
| GET | `/patients` | receptionist | Cari `q` |
| POST | `/patients` | receptionist | Walk-in |
| GET/PUT | `/patients/me` | patient | Profil sendiri (**didefinisikan sebelum** `/patients/{patient}`) |
| GET/PUT | `/patients/{patient}` | receptionist | Detail/ubah |
| POST | `/appointments` | patient, receptionist | **Booking (30%)** |
| GET | `/appointments` | auth | Pasien: miliknya; resepsionis: semua + filter (`date` atau `from`+`to`, `doctor_id`, `patient_id`, `status`) |
| GET | `/appointments/{id}` | policy | Detail |
| PATCH | `/appointments/{id}/cancel` | policy | Batal (atomik) |
| PATCH | `/appointments/{id}/reschedule` | receptionist | Pindah dokter/slot (`doctor_id`, `slot_start`), hanya `BOOKED`, atomik; error sama dengan booking |
| PATCH | `/appointments/{id}/complete` | receptionist | Selesai (atomik) |
| PATCH | `/appointments/{id}/no-show` | receptionist | No-show (atomik) |
| PUT | `/appointments/{id}/medical-record` | receptionist | Upsert, hanya `COMPLETED` |
| GET | `/appointments/{id}/medical-record` | policy | Baca |
| GET | `/patients/{patient}/medical-records` | policy | Riwayat |

Respons booking: `201` booking baru, `200` jika idempotent (FR-33), `409`/`422` sesuai tabel kode.

Bentuk respons appointment (GET `/appointments`, GET `/appointments/{id}`):

```jsonc
{ "data": { "id": 1, "doctor_id": 1, "patient_id": 2, "booked_by": 3,
  "booked_by_role": "patient", // "patient" | "receptionist", hanya di GET
  "slot_start": "2026-12-07T00:00:00+00:00", "slot_end": "2026-12-07T00:30:00+00:00",
  "status": "BOOKED", "reason": null, "has_medical_record": false, // hanya di GET, hanya untuk resepsionis
  "cancelled_at": null, "cancelled_by": null, "cancel_reason": null,
  "doctor": { "id": 1, "name": "...", "specialization": "..." },
  "patient": { "id": 2, "full_name": "...", "medical_record_no": "RM-000002" } } }
```

Bentuk respons auth (dipakai klien Vue):
- `POST /auth/login` → `{ "data": { "token": "…", "user": { "id", "name", "email", "role" } } }`
- `GET /auth/me` → `{ "data": { "id", "name", "email", "role" } }` (ditambah profil `patient` bila role pasien)
- Kredensial salah → `422 VALIDATION_ERROR` (bukan 401, supaya klien tidak mengira sesi kedaluwarsa).

## 7. Alur Booking & Keputusan Konkurensi

```mermaid
sequenceDiagram
    participant A as Pasien A
    participant B as Pasien B
    participant API as Laravel
    participant DB as MySQL
    A->>API: POST /appointments (dokter 1, 10:00)
    B->>API: POST /appointments (dokter 1, 10:00)
    API->>API: validasi slot (grid, jadwal, waktu)
    API->>DB: INSERT (A)
    API->>DB: INSERT (B) — menunggu commit A
    DB-->>API: A: commit OK
    DB-->>API: B: Duplicate entry (1062)
    API-->>A: 201 Created
    API-->>B: 409 SLOT_TAKEN
```

### Kerangka `BookingService::book()`

```php
public function book(Patient $patient, Doctor $doctor, CarbonImmutable $slotStart, User $actor, ?string $reason): array
{
    $this->slots->assertBookable($doctor, $slotStart);       // 422 bila tidak valid (tanpa lock)

    try {
        $appointment = DB::transaction(fn () => Appointment::create([
            'doctor_id'  => $doctor->id,
            'patient_id' => $patient->id,
            'booked_by'  => $actor->id,
            'slot_start' => $slotStart,
            'slot_end'   => $slotStart->addMinutes(config('clinic.slot_minutes')),
            'status'     => AppointmentStatus::Booked,
            'reason'     => $reason,
        ]), attempts: 3);                                    // retry hanya untuk deadlock

        return [$appointment, true];                         // 201
    } catch (QueryException $e) {                            // ditangkap DI LUAR transaksi
        if (! DbErrors::isDuplicateKey($e)) throw $e;

        $existing = Appointment::active()
            ->where('doctor_id', $doctor->id)->where('slot_start', $slotStart)->first();

        if ($existing?->patient_id === $patient->id) return [$existing, false];   // 200 idempotent
        if (DbErrors::violates($e, 'appointments_patient_slot_active_unique')) throw new PatientOverlapException();
        throw new SlotTakenException();
    }
}
```

### Mengapa begini (ADR ringkas)

| Opsi | Keputusan | Alasan |
|---|---|---|
| Cek `SELECT` lalu `INSERT` | **Ditolak** | TOCTOU: dua request lolos cek bersamaan |
| Mutex/cache lock di aplikasi | **Ditolak** | Gagal di multi-proses/multi-server, bukan jaminan DB |
| `SELECT … FOR UPDATE` pada baris slot | Ditolak | Baris belum ada → gap lock, risiko deadlock |
| **Unique index + insert langsung + tangkap 1062** | **Dipilih** | Atomik di level DB, tanpa lock panjang, kode sederhana |
| Isolation level lebih tinggi | Tidak perlu | Unique constraint bekerja di semua level |

Menjaga server tetap responsif: transaksi hanya berisi satu `INSERT`, tidak ada I/O eksternal di dalamnya (notifikasi, jika ada, `afterCommit`), dan lookup idempotent dilakukan **setelah** transaksi selesai agar membaca data yang sudah ter-commit.

### Transisi status atomik

```php
$affected = Appointment::whereKey($id)->where('status', 'BOOKED')
    ->update(['status' => 'CANCELLED', 'cancelled_at' => now(), 'cancelled_by' => $actor->id]);

if ($affected === 0) throw new InvalidStateTransitionException();   // 409
```

Dua perubahan bersamaan tidak bisa sama-sama lolos karena syarat `status='BOOKED'` dievaluasi atomik oleh DB (mencegah lost update).

## 8. Perhitungan Slot

`SlotService::forDate($doctor, $date)`:
1. Tentukan hari ISO dari `$date` di zona `clinic.timezone`.
2. Ambil blok `doctor_schedules` hari itu; pecah per 30 menit dari `start_time` s.d. `end_time − 30m`.
3. Konversi ke UTC.
4. Ambil appointment aktif dokter pada rentang itu; tandai `is_available=false` untuk slot terisi.
5. Tandai `false` untuk slot yang melanggar BR-03.

`assertBookable()` memakai aturan yang sama (grid, jadwal, dokter aktif, waktu) dan melempar `SLOT_INVALID` / `SLOT_IN_PAST` / `SLOT_TOO_SOON` / `SLOT_TOO_FAR`. Hasilnya hanya pra-validasi; jaminan akhir tetap constraint DB.

## 9. Pembuktian Konkurensi & Lingkungan Laragon

- **Tes otomatis (Pest):** insert duplikat memunculkan `SlotTakenException`; slot batal bisa dipesan ulang; overlap pasien; idempotent; race cancel vs complete (dua update berurutan pada status yang sama).
- **Skrip demo:** `php artisan clinic:concurrency-test --requests=50` — membuat N pasien dan token, menembak `POST /appointments` serentak lewat `Http::pool`, lalu mencetak ringkasan: jumlah `201`/`409`/`5xx`, waktu respons, dan jumlah baris aktif di DB. Skenario B: satu pasien, dua dokter, jam sama.
- **Penting:** `php artisan serve` memakai built-in server PHP yang memproses satu request sekali (single process), sehingga request "serentak" sebenarnya antre dan tes tampak aman secara semu. Di Windows (Laragon) opsi multi-worker bawaan PHP (`PHP_CLI_SERVER_WORKERS`) **tidak didukung**. Jalankan API lewat **Apache Laragon** (default, virtual host `.test`, document root `backend/public`) untuk tes konkurensi.
- **Sanity check:** pastikan server benar-benar paralel; di keluaran `clinic:concurrency-test`, waktu selesai request harus saling tumpang tindih, bukan berderet rapi satu per satu.
- Simpan keluaran tes sebagai bukti di `docs/evidence/`. Untuk demo, tunjukkan juga perilaku **tanpa** unique index (rollback migration) agar kontrasnya terlihat.

## 10. Keamanan

- Sanctum token berumur terbatas; hapus token saat logout.
- `role` middleware di route + Policy di level objek; `patient_id` pasien selalu dari token.
- FormRequest untuk setiap input; `$fillable` eksplisit; tidak ada `DB::raw` dengan interpolasi input.
- CORS hanya mengizinkan origin klien Vue; rate limit: login 5/menit per email+IP dan 30/menit per IP, booking 30/menit per user.
- Handler pusat menyembunyikan detail error internal (AC-09); jangan log token/password.

## 11. Konfigurasi `config/clinic.php`

```php
return [
    'timezone'            => 'Asia/Makassar',
    'slot_minutes'        => 30,
    'min_lead_minutes'    => 60,
    'booking_horizon_days'=> 30,
    'cancel_cutoff_hours' => 2,
];
```

## 12. Tier 1 — Struktur Klien Vue

- `src/api/client.ts`: satu instance axios; interceptor request (Bearer), interceptor respons (401 → logout; mapping `code` → pesan; `SLOT_TAKEN` → picu refresh slot).
- `src/stores/`: `auth` (token, user, role), `booking` (dokter terpilih, tanggal, slot).
- `src/router/`: guard berdasarkan `role`; dua shell terpisah (pasien, resepsionis).
- `src/types/`: tipe TypeScript mengikuti kontrak API (§6).
- State wajib di setiap halaman data: loading (skeleton), empty, error. Detail visual di `DESIGN.md`.
