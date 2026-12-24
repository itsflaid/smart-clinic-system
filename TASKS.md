# TASKS.md — Papan Kanban Eksekusi

> Kerjakan **berurutan**, satu task per giliran (lihat `RULES.md` §0). Centang `[x]` saat **Definition of Done (DoD)** terpenuhi. Pindahkan task yang sedang dikerjakan ke **In Progress**.
> Backend dulu, frontend mengikuti `DESIGN.md`. ★ = bagian inti 30% (prioritas tertinggi).

## In Progress

_(kosong)_

## Done

_(kosong)_

---

## Backlog

### Fase 0 — Setup

- [x] **T-001** Inisialisasi monorepo: folder `backend/`, `frontend/`, taruh semua `.md` di root, `.gitignore`.
  - Status: struktur sudah ada di zip. Sisa: `git init` dan commit pertama (lakukan di mesin lu).
- [x] **T-002** Proyek Laravel 13 di `backend/` (skeleton resmi v13.11.0, API-only, Sanctum setara `install:api`, `config/clinic.php`, `config/cors.php`, `.env.example` MySQL Laragon).
  - Status: **selesai**. Dependensi terpasang, database `clinic` + `clinic_testing` dibuat, migration jalan, vhost Apache `clinic-api.test` aktif, `GET /api/v1/ping` → 200.
  - Catatan lingkungan: Laragon hanya menyediakan MySQL 5.7.33 (bukan 8). Skema tetap kompatibel (generated column + unique index InnoDB).
- [x] **T-003** Pest 4 + Laravel Pint (script `composer test`, `composer lint`, `composer lint:check`).
  - Status: **selesai**. `composer test` hijau, `composer lint:check` bersih.
- [x] **T-004** Penanganan error pusat: `DomainException` (abstract) + `ApiExceptionRenderer` (format seragam sesuai `ARCHITECTURE.md` §6).
  - Status: **selesai**. Tes baseline hijau; 500 tidak membocorkan detail.
- [x] **T-005** Lokalisasi pesan validasi Bahasa Indonesia: `php artisan lang:publish`, tambah `lang/id` (termasuk `validation.php`), set `APP_LOCALE=id` dan `APP_FALLBACK_LOCALE=en`.
  - Status: **selesai**. `tests/Feature/LocalizationTest.php` membuktikan pesan 422 berbahasa Indonesia tanpa kunci mentah.

### Fase 1 — Database & Model

- [x] **T-010** Enum `UserRole`, `AppointmentStatus`. (dep: T-002)
  - Status: **selesai**. `tests/Unit/EnumsTest.php`.
- [x] **T-011** Migration + model: `users` (tambah `role`), `patients`, `doctors`, `doctor_schedules`. (dep: T-010)
  - Status: **selesai**. FK `restrictOnDelete`, cast enum/boolean/date, relasi eksplisit; nomor RM diisi hook model.
- [x] **T-012** ★ Migration `appointments` dengan kolom generated `is_active` dan **dua unique index** bernama eksplisit. (dep: T-011)
  - Status: **selesai**. `tests/Feature/AppointmentIntegrityTest.php` membuktikan 1062 untuk duplikat dokter+slot dan pasien+slot, slot batal bisa dipesan ulang, `is_active` tidak fillable.
- [x] **T-013** Migration + model `medical_records` (1:1 ke appointment, unique `appointment_id`). (dep: T-012)
  - Status: **selesai**. Relasi 1:1 diuji di `SchemaTest`.
- [x] **T-014** Factories dan seeder: 1 resepsionis, 5 dokter (jadwal Senin–Sabtu, ada blok istirahat), 20 pasien, akun demo terdokumentasi. (dep: T-013)
  - Status: **selesai**. `DatabaseSeeder` idempoten; akun demo: `resepsionis@clinic.test` dan `pasien01..20@clinic.test` (password `password`).

### Fase 2 — Auth & Akses

- [x] **T-020** Register pasien (transaksi: user + patient + nomor RM), login, logout, `me`. (dep: T-014)
  - Status: **selesai**. `AuthService`, `AuthController`, FormRequest, `UserResource`/`PatientResource`; tes sukses, email duplikat, kredensial salah, logout mencabut token.
- [x] **T-021** Middleware `EnsureRole`, throttle login (5/menit). (dep: T-020)
  - Status: **selesai**. Alias `role` terdaftar; tes 403/401 dan 429.
- [x] **T-022** Policy: `AppointmentPolicy`, `PatientPolicy`, `MedicalRecordPolicy`. (dep: T-021)
  - Status: **selesai**. `PolicyTest` membuktikan pasien tidak bisa melihat appointment/rekam medis/profil pasien lain; AC-08 diuji di `RoleAccessTest`. Uji AC-07 level route menyusul di T-050/T-061.

### Fase 3 — Dokter, Jadwal, Slot

- [x] **T-030** Endpoint baca dokter: list (filter spesialisasi), detail + jadwal. (dep: T-022)
  - Status: **selesai**. `DoctorService`, `DoctorResource`, tes untuk dokter nonaktif, filter, detail, dan 404 seragam.
- [x] **T-031** Resepsionis: CRUD dokter (nonaktifkan, bukan hapus) + `PUT /doctors/{id}/schedules` (validasi tidak overlap, selaras grid 30 menit). (dep: T-030)
  - Status: **selesai**. `UpdateSchedulesRequest` menolak overlap dan jam di luar grid; jadwal diganti dalam transaksi.
- [x] **T-032** `SlotService`: `forDate()` dan `assertBookable()` sesuai `ARCHITECTURE.md` §8. (dep: T-031)
  - Status: **selesai**. Tes mencakup grid 30 menit, blok istirahat, konversi WITA↔UTC, lampau/terlalu cepat/terlalu jauh, dokter nonaktif.
- [x] **T-033** `GET /doctors/{id}/slots?date=` dengan `is_available`. (dep: T-032)
  - Status: **selesai**. Slot terisi ditandai `false`; tanggal tidak valid → 422.

### Fase 4 — ★ Booking Inti (The 30% Hard Problem)

- [x] **T-040** ★ Exception domain `SlotTakenException` (409), `PatientOverlapException` (409), `SlotInvalidException` + helper `DbErrors` (`isDuplicateKey`, `violates($e, $indexName)`). (dep: T-004, T-012)
  - Status: **selesai**. Deteksi duplikat memakai `errorInfo[1] === 1062`, bukan teks pesan mentah; `violates` mencocokkan nama index.
- [x] **T-041** ★ `BookingService::book()` sesuai kerangka `ARCHITECTURE.md` §7 (insert langsung, tangkap 1062 di luar transaksi, idempotent). (dep: T-032, T-040)
  - Status: **selesai**. `bookFor()` menurunkan `patient_id` dari token; transaksi hanya satu INSERT dengan retry deadlock; lookup idempotent setelah commit.
- [x] **T-042** ★ `POST /appointments`: FormRequest, `patient_id` dari token untuk pasien, Resource, status 201/200/409/422. (dep: T-041)
  - Status: **selesai**. `patient_id` body diabaikan untuk pasien, wajib untuk resepsionis; `AppointmentResource` dipakai untuk kedua status.
- [x] **T-043** ★ Feature test berurutan: duplikat → 409 `SLOT_TAKEN`; cancel lalu pesan ulang → 201 (AC-03); overlap pasien → 409 `PATIENT_OVERLAP`; idempotent → 200 (AC-04); semua kasus AC-06. (dep: T-042)
  - Status: **selesai**. `tests/Feature/BookingFlowTest.php`: 8 tes / 40 assertion hijau.
- [x] **T-044** ★ `php artisan clinic:concurrency-test --requests=50` memakai `Http::pool`: skenario A (N pasien, 1 slot, AC-01) dan B (1 pasien, 2 dokter, AC-02); cetak ringkasan 201/409/5xx, waktu respons, dan jumlah baris aktif di DB. (dep: T-042)
  - Status: **selesai**. Opsi `--requests`, `--scenario`, `--url`, `--host`; smoke test 4 request memakai Apache Laragon menghasilkan 1×201 + 3×409 (A) dan 1×201 + 1×409 (B), nol 5xx, waktu antar-request tumpang tindih.
  - DoD: berjalan terhadap API yang diserve **Apache Laragon** (virtual host `.test`, root `backend/public`), bukan `artisan serve`. Keluaran memperlihatkan waktu request yang tumpang tindih (bukti paralel).
- [x] **T-045** ★ Jalankan T-044, simpan keluaran ke `docs/evidence/` (termasuk run **tanpa** unique index untuk kontras demo). (dep: T-044)
  - Status: **selesai**. `docs/evidence/concurrency-50.txt`: A = 1×201 + 49×409 `SLOT_TAKEN`, B = 1×201 + 1×409 `PATIENT_OVERLAP`, nol 5xx, 49/50 request tumpang tindih. `concurrency-no-index-contrast.txt`: A = 20×201/20 baris aktif, B = 2×201/2 baris aktif; index + FK dipulihkan di `finally` dan diverifikasi.
  - DoD: AC-01 dan AC-02 terbukti: tepat 1 sukses, sisanya 409, nol `5xx`.

### Fase 5 — Siklus Appointment

- [x] **T-050** `GET /appointments` (pasien: miliknya; resepsionis: semua + filter tanggal/dokter/status/pasien) dan `GET /appointments/{id}`. (dep: T-042)
  - Status: **selesai**. `AppointmentService::list/find` memakai policy; filter divalidasi (`status` memakai enum). Resource menyertakan doctor/patient bila dimuat.
- [x] **T-051** `PATCH /appointments/{id}/cancel`: update atomik bersyarat; pasien terikat cutoff 2 jam, resepsionis bebas. (dep: T-050)
  - Status: **selesai**. `CANCEL_WINDOW_PASSED` (422) untuk pasien; resepsionis bebas; slot terbebas lewat generated `is_active`.
- [x] **T-052** `PATCH .../complete` dan `.../no-show` (atomik; no-show hanya setelah `slot_start`). (dep: T-051)
  - Status: **selesai**. No-show sebelum `slot_start` → 422 `VALIDATION_ERROR` pada field `slot_start`; route juga dibatasi `role:receptionist`.
- [x] **T-053** ★ Tes AC-05: cancel vs complete pada appointment yang sama → satu sukses, satu `409 INVALID_STATE_TRANSITION`. (dep: T-052)
  - Status: **selesai**. Diuji dua arah (cancel→complete dan complete→cancel) plus status akhir tidak bisa diubah; `AppointmentLifecycleTest` 10 tes hijau.

### Fase 6 — Pasien & Rekam Medis

- [x] **T-060** Endpoint pasien: resepsionis CRUD + cari; pasien `GET/PUT /patients/me` (route `me` sebelum `{patient}`). (dep: T-022)
  - Status: **selesai**. `PatientService` + `PatientController`: `GET /patients?q=`, `POST /patients` (201, walk-in tanpa `user_id`), `GET/PUT /patients/me` (dari token), `GET/PUT /patients/{patient}` (resepsionis). DELETE tidak disediakan sesuai kontrak dan FK `restrictOnDelete`.
- [x] **T-061** Rekam medis: upsert (hanya `COMPLETED`, resepsionis), baca per appointment, riwayat per pasien; pasien hanya miliknya. (dep: T-052, T-060)
  - Status: **selesai**. `PUT /appointments/{id}/medical-record` mengembalikan 200 untuk create/update (idempoten); `GET` per appointment dan `GET /patients/{id}/medical-records` mengikuti policy. `PatientMedicalRecordTest` 8 tes / 58 assertion hijau; otorisasi dan penolakan appointment non-`COMPLETED` (409 `INVALID_STATE_TRANSITION`) diuji.
  - DoD: tes otorisasi + tes menolak appointment non-`COMPLETED`.

### Fase 7 — Frontend Vue _(acuan desain: `DESIGN.md`, tema Soft Friendly)_

- [x] **T-070** Init Vue 3 + Vite + TS + Tailwind + Pinia + Router + axios; token `DESIGN.md` → konfigurasi Tailwind; halaman `/styleguide`.
  - Status: **selesai**. Setup dasar dan token sudah terpasang; komponen dasar (`BaseButton`, `BaseInput`, `BaseSelect`, `BaseTextarea`, `StatusBadge`, `SkeletonBlock`, `EmptyState`, `ErrorState`, `ConfirmDialog`, `ToastHost`, `DataTable`) plus komponen domain (`DoctorCard`, `DayStrip`, `SlotPicker`, `AppointmentCard`) dibuat memakai token, tanpa hex/px liar dan tanpa pustaka UI baru. `DESIGN.md` di root adalah satu-satunya sumber kebenaran desain.
  - DoD: `/styleguide` menampilkan semua token dan komponen beserta state-nya; tidak ada hex/px liar di komponen. Terverifikasi: lint, type-check, build, 31 tes Vitest hijau.
  - Catatan: Node ≥ 22.22.2; install dengan `npm ci` (lockfile disertakan). `npm install` polos di npm 10.9.x bisa gagal (`Cannot read properties of null (reading 'edgesOut')`); solusinya `npm ci` atau npm ≥ 11.
- [x] **T-071** Klien API (`src/api/client.ts`) + interceptor (401 → logout, error → `ApiError` dengan `code`) + tipe di `src/types/`. Pemulihan `SLOT_TAKEN` (refresh slot) dikerjakan di T-073 lewat `ApiError.code`.
- [x] **T-072** Store auth, halaman login/register, route guard per role, dua shell.
  - Status: **selesai**. Login/register memakai komponen dan token `DESIGN.md`; `auth.register()` menyimpan sesi; rute pasien/resepsionis bersarang di shell masing-masing dengan guard per role. Halaman yang belum ada memakai `PlaceholderView` sementara.
  - DoD: error API tampil per field, tombol nonaktif saat request, redirect login hanya untuk path internal, navigasi shell sesuai role. Terverifikasi: lint, type-check, build, 37 tes Vitest hijau.
- [x] **T-073** Alur pasien: daftar dokter → pilih tanggal/slot → konfirmasi booking → riwayat + batal. Tangani konflik 409 dengan pesan jelas dan slot ter-refresh.
  - Status: **selesai**. Beranda, daftar dokter + filter, booking (DayStrip/SlotPicker/ringkasan), janji saya (tab, batal via dialog, rekam medis), dan profil sendiri. `SLOT_TAKEN` memicu toast warning, refresh slot, hapus pilihan, dan fokus ke slot tersedia pertama; `PATIENT_OVERLAP` menautkan ke daftar janji.
  - DoD: state loading/empty/error tiap halaman, tombol dinonaktifkan saat request, batas batal H−2 jam dipatuhi di UI (BR-04). Terverifikasi: lint, type-check, build, 48 tes Vitest hijau.
- [x] **T-074** Alur resepsionis: dashboard jadwal harian, booking atas nama pasien, CRUD pasien/dokter/jadwal, tandai selesai/no-show, form rekam medis.
  - Status: **selesai**. Dashboard + jadwal per dokter, daftar janji dengan filter dan aksi status, buat janji atas nama pasien (termasuk penanganan `SLOT_TAKEN`), CRUD pasien + riwayat, CRUD dokter + editor jadwal, form rekam medis untuk janji selesai; `PlaceholderView.vue` dihapus.
  - DoD: payload dikirim sebagai salinan agar tidak berubah setelah reset/isi ulang form. Terverifikasi: lint, type-check, build, 54 tes Vitest hijau.")}
- [x] **T-075** State loading/empty/error di seluruh halaman; nonaktifkan tombol saat request berjalan.
  - Status: **selesai**. Audit seluruh view: skeleton/error/empty hadir di semua halaman data (profil ditambah empty state), aksi resepsionis dinonaktifkan saat request (status janji, batal janji, CRUD pasien/dokter, editor jadwal). `BaseButton` otomatis disabled saat `loading`.
  - DoD: ada tes yang memastikan tombol aksi disabled selama permintaan berjalan. Terverifikasi: lint, type-check, build, 55 tes Vitest hijau.")}

### Fase 8 — Pengerasan & Demo

- [x] **T-080** Rate limit booking (30/menit/user); audit checklist keamanan `RULES.md` §5; pastikan AC-08 dan AC-09.
  - Status: **selesai**. Limiter bernama `booking` (30/menit per user id, fallback IP) dipasang di `POST /appointments`; respons 429 memakai envelope seragam `TOO_MANY_REQUESTS` + `Retry-After`. Audit §5: password hash, CORS origin dari `.env`, tanpa secret di repo, tanpa log token/password/rekam medis, policy pasien, AC-08/AC-09 sudah diuji.
  - DoD: tes kuota per user dan kuota tidak bersama antaruser. Terverifikasi: `composer lint` + `composer test` (82 tes, 433 asersi).")}
- [x] **T-081** Skrip demo presentasi: (1) happy path singkat, (2) tembakan 50 request serentak ke satu slot, (3) double-click idempotent, (4) cancel vs complete, (5) kontras tanpa unique index. Fokus edge case, bukan happy path.
  - Status: **selesai**. `docs/evidence/demo.ps1` menjalankan kelima skenario dan memanggil `clinic:concurrency-test` lewat Apache; `docs/evidence/README.md` mencatat cara pakai dan hasilnya.
  - DoD: sintaks skrip divalidasi dengan parser PowerShell; skenario memakai akun demo dan tidak mengubah kontrak API.")}
- [x] **T-082** Final check Definition of Done di `REQUIREMENTS.md` §10; `README.md` (setup Laragon, akun demo, cara menjalankan tes konkurensi) dan `AGENTS.md` dirapikan.
  - Status: **selesai**. `README.md` berisi prasyarat, setup backend/frontend, akun demo, perintah tes, aturan integritas, dan demo presentasi; `AGENTS.md` menegaskan pemakaian identitas git lokal. DoD §10 dicentang.
  - Verifikasi akhir: backend `composer install`, `key:generate`, `migrate --seed`, ping API lewat Apache `200`; `composer lint:check` + 82 tes / 433 asersi hijau. Frontend lint, type-check, build, 55 tes hijau.")}

### Fase 9 — Audit lanjutan

- [x] **T-090** Sumber janji di dashboard (via pasien vs via resepsionis).
  - Status: **selesai**. `AppointmentService::list/find/transition` eager-load `bookedBy`; `AppointmentResource` menambah `booked_by_role` (`patient|receptionist`) via `whenLoaded(bookedBy)` tanpa bocor data user lain. `ARCHITECTURE.md` §6 diperbarui dengan contoh respons GET appointment.
  - Frontend: `Appointment.booked_by_role?`; `dashboard.ts` menghitung `viaPatientToday/viaReceptionistToday` (tanpa yang dibatalkan) dan `sourceLabel()` null-safe; `ReceptionistHomeView` menampilkan hint sumber di kartu Janji hari ini serta label sumber di Janji mendatang dan kartu per dokter.
  - DoD: `composer test` 86 tes / 447 asersi hijau; `composer lint` bersih. Frontend `type-check`, `lint`, `test:unit -- --run` 75 tes, `build` hijau. Sanity `clinic:concurrency-test --requests=50 --scenario=both`: A 1x201 + 49x409 `SLOT_TAKEN`, B 1x201 + 1x409 `PATIENT_OVERLAP`, 0 5xx. Verifikasi manual Laragon: belum dijalankan di sesi ini.

- [x] **T-091** (opsional) Login throttle per email + IP.
  - Status: **selesai**. `AppServiceProvider` mendaftarkan limiter `login`: 5/menit per `email|IP` + 30/menit per IP. `POST /auth/login` memakai `throttle:login`; respons 429 tetap `TOO_MANY_REQUESTS`.
  - Tes: test lama RoleAccessTest tidak diubah dan tetap lolos; tambah 2 test (akun berbeda di IP sama tidak saling blokir; rotasi 31 email dari 1 IP kena 429). `Cache::flush()` ditambah di `beforeEach` RoleAccessTest untuk isolasi limiter array cache.
  - DoD: `composer test` 88 tes / 486 asersi hijau; `composer lint` bersih.

### Fase 10 — Audit UAS

- [x] **T-100** Normalisasi `slot_start` ke UTC sebelum insert dan filter tanggal eksklusif.
  - Status: **selesai**. `BookingService::book()` mengonversi ke UTC; `AppointmentService::list()` memakai `>= start` dan `< start+1 hari`. Tes offset (`+08:00`, `Z`, `+09:00`) di `BookingFlowTest`; data `clinic` diperiksa, tidak ada baris aktif di luar jadwal dokter.
  - DoD: tes baru merah sebelum perbaikan, hijau sesudahnya; `composer test` 89 tes hijau, Pint bersih.
- [x] **T-101** Perbaiki `docs/evidence/demo.ps1`.
  - Status: **selesai**. Body dikirim lewat file (PowerShell 5.1), `cancel_reason`, cancel setelah `COMPLETED` mengharapkan `409`, typo `Skenario`.
  - DoD: dijalankan penuh dua kali berturut-turut lewat `powershell`, keduanya selesai tanpa error.
- [x] **T-102** Dokter nonaktif terlihat oleh resepsionis.
  - Status: **selesai**. Filter `is_active` hanya untuk non-resepsionis; pilihan booking resepsionis tetap menyaring dokter aktif di klien. Tes baru di `DoctorApiTest`; FR-10 dan kontrak `GET /doctors` diperbarui.
  - DoD: tes baru merah sebelum perbaikan, hijau sesudahnya; Pint dan type-check bersih.
- [x] **T-103** Bukti konkurensi diukur di sisi server.
  - Status: **selesai**. `TraceRequestTiming` menambahkan `X-Trace-Start/End`; `reportTiming()` menghitung puncak paralel dan p95. Dokter demo dinonaktifkan setelah run. Bukti diregenerasi: A `201=1`, `409=49`, baris aktif 1, puncak 34; kontras 20/2 baris; index dan FK pulih.
  - DoD: bukti memakai header server, bukan waktu kirim klien. NFR-04 p95 1329 ms masih > 500 ms dan dilaporkan, target tidak diubah.
- [x] **T-104** Registrasi ganda dari database menjadi error validasi.
  - Status: **selesai**. `AuthService::register()` menangkap `QueryException` di luar transaksi dan memetakan `users_email_unique` ke `ValidationException`.
  - DoD: tes baru merah sebelum perbaikan, hijau sesudahnya; `assertDatabaseCount('users', 1)`.
- [x] **T-105** Syarat minimum PHP disamakan dengan lockfile.
  - Status: **selesai**. `composer.json` → `^8.4.1`; `composer update --lock` hanya mengubah `content-hash` dan `platform`; README, AGENTS, dan ARCHITECTURE diperbarui, termasuk alasan Pest 4.
- [x] **T-106** Sinkronisasi dokumen.
  - Status: **selesai**. Rujukan `PRD.md` di root diperbaiki (termasuk path relatif di dalamnya), pohon repo `ARCHITECTURE.md` §3 disesuaikan, rate limit login diseragamkan (5/menit per email+IP, 30/menit per IP), rujukan `Final_Project_pptx.pdf` yang tidak ada dihapus.

### Fase 11 — Laporan, detail, dan jadwal ulang

- [x] **T-110** fix(appointment): tombol Batalkan hanya untuk janji berstatus Dipesan
  - Status: **selesai**. Sebelumnya tombol tampil di semua status padahal server menolaknya. Tes per status akhir ditambahkan.

- [x] **T-111** feat(appointment): tampilkan kode janji JT di daftar, kartu, dashboard, dan riwayat
  - Status: **selesai**. Kode diturunkan dari id, tanpa migrasi.

- [x] **T-112** feat(appointment): cari janji berdasarkan nama, no. RM, atau kode JT
  - Status: **selesai**. Pencarian di klien atas daftar yang sudah difilter.

- [x] **T-113** feat(patient): rincian per kunjungan di riwayat pasien
  - Status: **selesai**. Data sudah diambil bersama riwayat, tidak ada request tambahan.

- [x] **T-114** feat(medical-record): tandai janji selesai yang rekam medisnya belum diisi
  - Status: **selesai**. Respons GET janji untuk resepsionis menambah has_medical_record; ARCHITECTURE.md §6 diperbarui.

- [x] **T-115** feat(medical-record): isi otomatis keluhan dari alasan booking
  - Status: **selesai**. Hanya saat rekam medis belum ada.

- [x] **T-116** feat(report): laporan harian, mingguan, dan bulanan dengan unduh CSV dan cetak
  - Status: **selesai**. Filter from/to di API, created_at pasien untuk resepsionis, tanpa dependency baru.

- [x] **T-117** feat(medical-record): cetak resume kunjungan
  - Status: **selesai**. Halaman cetak memakai dialog cetak browser.

- [x] **T-118** feat(appointment): jadwal ulang janji oleh resepsionis
  - Status: **selesai**. Satu UPDATE bersyarat, bentrok dijaga unique index yang sama dengan booking.
