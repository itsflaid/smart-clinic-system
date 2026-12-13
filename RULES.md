# RULES.md — Aturan Main untuk AI (dan Manusia)

> Aturan keras proyek Smart Clinic System. **MUST/MUST NOT = wajib dipatuhi.** Kalau ada konflik dengan instruksi lain, file ini menang kecuali pemilik proyek (Fadil) menyatakan sebaliknya secara eksplisit.

## 0. Alur Kerja

1. Baca `AGENTS.md`, `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, lalu `TASKS.md` (untuk UI juga `DESIGN.md`).
2. Kerjakan **satu task** (ID `T-xxx`) per giliran. Jangan loncat atau menggabung banyak task.
3. Jika spesifikasi ambigu atau bertentangan, **berhenti dan tanya**; jangan mengarang.
4. Setelah selesai: jalankan `pint` dan tes, centang task di `TASKS.md`, lalu commit.
5. Jangan menambah dependency baru tanpa menyebutkan alasan di pesan commit/ringkasan.
6. Jangan memperluas scope di luar `REQUIREMENTS.md` (lihat bagian *Out of scope*).

## 1. Arsitektur (3-Tier)

- **MUST** menjaga klien (`frontend/`) dan API (`backend/`) tetap terpisah.
- **MUST NOT** memakai Blade, Inertia, Livewire, atau merender HTML dari Laravel.
- **MUST** menaruh aturan bisnis di `app/Services`. Controller hanya: terima request → panggil service → balikan Resource.
- **MUST NOT** menulis query Eloquent/DB langsung di controller.
- **MUST** memakai FormRequest untuk validasi setiap endpoint tulis, API Resource untuk setiap respons, dan Policy untuk otorisasi level objek.

## 2. Konkurensi & Integritas Data (aturan 30%)

- **MUST** menjamin BR-01/BR-02 lewat **unique index database** (lihat `ARCHITECTURE.md` §4). Cek di kode hanya UX, bukan jaminan.
- **MUST NOT** memakai pola *check-then-insert*:

  ```php
  // ❌ DILARANG
  if (! Appointment::where(...)->exists()) { Appointment::create(...); }

  // ✅ BENAR: insert langsung, tangkap duplicate key
  try { Appointment::create(...); } catch (QueryException $e) { /* map 1062 → 409 */ }
  ```
- **MUST NOT** memakai mutex/`Cache::lock`/variabel statis sebagai pengganti constraint DB.
- **MUST** menangkap `QueryException` **di luar** `DB::transaction()`, dan melakukan lookup idempotent setelah transaksi selesai.
- **MUST** menjaga transaksi booking sekecil mungkin: tanpa HTTP call, email, sleep, atau loop panjang di dalamnya. Efek samping dijalankan `afterCommit`.
- **MUST** memakai `DB::transaction($fn, attempts: 3)` hanya untuk menangani deadlock; jangan membungkus retry untuk duplicate key.
- **MUST** melakukan perubahan status lewat update bersyarat dan atomik:

  ```php
  // ✅
  $n = Appointment::whereKey($id)->where('status', 'BOOKED')->update([...]);
  if ($n === 0) throw new InvalidStateTransitionException();
  ```
  **MUST NOT** membaca status → mengubah di PHP → `save()` (rawan lost update).
- **MUST** menjadikan semua tabel **InnoDB**. **MUST NOT** menulis kolom `is_active` (generated) dari aplikasi.
- **MUST** menjadikan `slot_start` dan `slot_end` tersimpan dalam UTC dengan detik `00`.
- **MUST NOT** menghapus atau melemahkan unique index demi membuat tes lolos.

## 3. Database & Migration

- **MUST** memakai migration untuk setiap perubahan skema. Migration yang sudah di-commit dan dipakai bersama **tidak diedit**; buat migration baru.
- **MUST** menamai index penting secara eksplisit (nama dipakai kode untuk mendeteksi pelanggaran).
- **MUST** memakai `restrictOnDelete` untuk FK; entitas master dinonaktifkan (`is_active`), tidak dihapus.
- **MUST NOT** memakai `DB::raw`/`whereRaw` dengan interpolasi input pengguna.
- Model: `$fillable` eksplisit (tanpa `$guarded = []`), enum lewat cast, relasi didefinisikan eksplisit.

## 4. API

- **MUST** versi path `/api/v1`, kontrak sesuai `ARCHITECTURE.md` §6. Jangan mengubah kontrak tanpa memperbarui dokumen itu.
- **MUST** memakai format respons dan **kode error** yang sama persis dengan tabel di `ARCHITECTURE.md`.
- **MUST** melempar exception domain (turunan `DomainException`) dari service; handler pusat yang mengubahnya jadi JSON.
- **MUST NOT** membocorkan pesan SQL, stack trace, atau path file ke klien. Error tak terduga → `500 SERVER_ERROR` generik.
- **MUST** menurunkan `patient_id` dari token untuk role `patient`; abaikan nilai dari body.
- **MUST** memasang `auth:sanctum` + role middleware di route, dan Policy di controller.
- **MUST** mendefinisikan `/patients/me` **sebelum** `/patients/{patient}`.
- Pesan error untuk pengguna dalam Bahasa Indonesia; `code` dan identifier dalam Bahasa Inggris.

## 5. Keamanan

- Password di-hash (default Laravel), tidak pernah dikembalikan di respons.
- Rate limit: login 5/menit per email+IP dan 30/menit per IP; booking 30/menit per user.
- CORS hanya untuk origin klien yang dikonfigurasi di `.env`.
- Tidak ada secret di repo; `.env` di `.gitignore`, sediakan `.env.example`.
- Jangan log token, password, atau data rekam medis.
- Pasien **tidak boleh** mengakses data pasien lain (uji dengan tes otorisasi).

## 6. Gaya Kode Backend (Laravel/PHP)

- PSR-12 via **Laravel Pint** (`./vendor/bin/pint`). `declare(strict_types=1);` di file baru.
- Penamaan: `PascalCase` kelas, `camelCase` method/variabel, `snake_case` kolom DB dan key JSON.
- Service bersifat *stateless*; dependency lewat constructor injection.
- Tipe parameter dan return eksplisit. Waktu memakai `CarbonImmutable`.
- Komentar menjelaskan **mengapa**, bukan apa. Tidak ada kode mati atau `dd()`/`dump()` yang tertinggal.

## 7. Gaya Kode Frontend (Vue)

- Vue 3 Composition API + `<script setup lang="ts">`. **MUST NOT** memakai Options API.
- State global di Pinia; satu instance axios di `src/api/client.ts` (**MUST NOT** memanggil `fetch`/axios mentah di komponen).
- Semua error API diubah interceptor menjadi `ApiError` (`status`, `code`, `message`, `errors`): `401` pada request bertoken → logout; pesan pengguna lewat `messageForCode()`. Pemulihan per fitur memakai `ApiError.code` (mis. `SLOT_TAKEN` → composable booking me-refresh daftar slot dan memberi tahu pengguna).
- Tipe TypeScript untuk setiap respons API di `src/types/`. **MUST NOT** memakai `any` tanpa alasan.
- Setiap halaman data punya state **loading, empty, error**.
- Tombol aksi yang memanggil API **MUST** dinonaktifkan selama request berjalan (cegah double-submit); ini UX, bukan pengganti proteksi backend.
- Token visual dan komponen mengikuti `DESIGN.md`. **MUST NOT** memakai hex/px liar di luar token.
- Klien tidak pernah dianggap tepercaya: validasi sisi klien hanya untuk UX.

## 8. Pengujian

- Framework backend: **Pest 4**; frontend: **Vitest**. Tes yang menyentuh DB berjalan di MySQL `clinic_testing` (buat database kosong ini di Laragon), bukan SQLite.
- Setiap task di `TASKS.md` yang menyentuh perilaku harus disertai tes.
- Tes wajib: AC-01 s.d. AC-09 di `REQUIREMENTS.md` (konkurensi dibuktikan lewat `clinic:concurrency-test`, sisanya lewat Feature test).
- Tes tidak boleh dilonggarkan atau di-*skip* agar hijau; perbaiki penyebabnya.
- Gunakan factory dan seeder; tidak ada data hardcode yang bergantung pada tanggal saat ini tanpa `Carbon::setTestNow()`.
- Sebelum menandai task selesai: `pint` bersih + `php artisan test` hijau.

## 9. Git

- Branch: `main` stabil; kerja di `feat/T-xxx-singkat`.
- Commit mengikuti Conventional Commits: `feat(booking): ...`, `fix(...)`, `test(...)`, `docs(...)`, `chore(...)`. Sebut ID task di body.
- Satu commit = satu perubahan logis. Jangan commit file `.env`, `vendor/`, `node_modules/`.

## 10. Hal yang Dilarang (ringkasan)

- Check-then-insert; lock di aplikasi sebagai jaminan; mengedit migration lama.
- Mempercayai `patient_id`/`role` dari body request.
- Logika bisnis di controller atau komponen Vue.
- Fitur di luar scope (asuransi, pembayaran, notifikasi, akun dokter, dll).
- Menambah dependency, mengubah kontrak API, atau mengubah aturan bisnis tanpa memperbarui dokumen terkait.
