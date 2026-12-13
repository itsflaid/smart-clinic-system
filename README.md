# Smart Clinic System

Sistem reservasi klinik pratama untuk UAS Vibe Coding (Tema 1). Pasien dapat
melihat dokter, memilih slot, memesan janji, dan membatalkan sebelum batas
waktu; resepsionis mengelola pasien, dokter, jadwal, status janji, dan rekam
medis.

Arsitektur: **Vue 3 + TypeScript (Vite)** → **REST API Laravel 13** → **MySQL**.
Backend adalah *layered monolith* satu aplikasi, bukan microservices.

## Prasyarat

| Komponen | Versi / catatan |
|---|---|
| PHP | ≥ 8.4.1 (dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`) |
| Composer | terpasang di PATH |
| MySQL | 8 disarankan; lingkungan lokal terverifikasi di MySQL 5.7.33 (Laragon) |
| Node | ≥ 22.22.2 + npm 10 |
| Laragon | Apache + MySQL aktif |

Buat dua database di MySQL: `clinic` (aplikasi) dan `clinic_testing` (tes Pest).
Keduanya memakai user yang sama seperti di `backend/.env`.

## Menjalankan aplikasi

### 1. Backend (API)

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
```

`migrate --seed` membuat skema + akun demo. Untuk migrasi tanpa data demo,
pakai `php artisan migrate`.

Buat virtual host Apache di Laragon:

- Nama: `clinic-api.test`
- Document root: `backend/public`
- Restart Apache setelah menambah vhost.

Tambahkan `127.0.0.1 clinic-api.test` ke `C:\Windows\System32\drivers\etc\hosts`
jika ingin mengakses lewat nama domain. Jika file `hosts` tidak bisa diubah,
tetap bisa mengirim header Host:

```bash
curl -H "Host: clinic-api.test" http://127.0.0.1/api/v1/ping
```

> Tes konkurensi **wajib** memakai Apache Laragon. `php artisan serve`
> memproses satu request per proses sehingga tidak bisa membuktikan race.

### 2. Frontend

```powershell
cd frontend
npm ci
npm run dev
```

Buka <http://localhost:5173>. URL API diambil dari `frontend/.env` (contoh di
`.env.example`: `VITE_API_URL=http://clinic-api.test/api/v1`). Salin ke `.env`
jika origin API berbeda.

Gunakan `npm ci`, bukan `npm install` polos, agar mengikuti lockfile.

## Akun demo

Semua akun memakai password `password`.

| Role | Email |
|---|---|
| Resepsionis | `resepsionis@clinic.test` |
| Pasien | `pasien01@clinic.test` … `pasien20@clinic.test` |

Akun baru juga bisa dibuat lewat halaman `/register`: dibuat user + data pasien
+ nomor rekam medis, lalu langsung bisa login.

## Perintah pengembangan dan tes

Backend (`cd backend`):

```bash
composer lint          # Pint, format otomatis
composer lint:check    # Pint, tanpa mengubah file
composer test          # Pest + artisan test (DB: clinic_testing)
php artisan clinic:concurrency-test --requests=50 --scenario=both
```

Frontend (`cd frontend`):

```bash
npm run lint
npm run type-check
npm run test:unit -- --run
npm run build
```

Task hanya ditandai selesai bila lint, type-check, tes, dan build hijau.

## Alur utama

1. Pasien login → pilih dokter → pilih tanggal dan slot → konfirmasi.
2. Jika slot diambil orang lain, respons `409 SLOT_TAKEN`: UI menampilkan
   toast, menyegarkan slot, dan memindahkan fokus ke slot tersedia pertama.
3. Janji tampil di "Janji saya" dengan tab status; batal hanya sebelum H−2 jam
   (BR-04).
4. Resepsionis memantau jadwal harian, membuat janji atas nama pasien,
   mengubah status (`COMPLETED` / `NO_SHOW` / `CANCELLED`), dan mengisi rekam
   medis untuk janji selesai.

## Aturan integritas yang tidak bisa ditawar

- Integritas slot dijamin **unique index InnoDB** pada
  `(doctor_id, slot_start, is_active)` dan `(patient_id, slot_start, is_active)`.
- Dilarang check-then-insert, kunci aplikasi, atau read-modify-write untuk
  status. Perubahan status memakai `UPDATE ... WHERE status = 'BOOKED'` lalu
  memeriksa jumlah baris yang terpengaruh.
- `QueryException` kode `1062` ditangkap **di luar** transaksi. Booking oleh
  pasien yang sama di slot yang sama bersifat idempoten (`200` dengan ID yang
  sama); pasien lain mendapat `409 SLOT_TAKEN` / `PATIENT_OVERLAP`.
- `patient_id` untuk role pasien selalu diambil dari token, bukan dari body.
- Rate limit: login `5/menit` per email+IP dan `30/menit` per IP; booking `30/menit` per user.
- Semua error API memakai envelope seragam; error tak terduga menjadi `500`
  generik tanpa SQL/stack trace.

Detail kontrak dan aturan ada di `ARCHITECTURE.md`, `RULES.md`, dan
`REQUIREMENTS.md`.

## Demo presentasi

Skrip `docs/evidence/demo.ps1` menjalankan happy path, double-click idempoten,
cancel vs complete, lalu bukti konkurensi 50 request serentak. Dari root repo:

```powershell
powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1
powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1 -IncludeContrast
```

Opsi `-IncludeContrast` melepaskan unique index sebentar untuk menunjukkan
booking ganda, lalu memulihkan index dan foreign key di blok `finally`.
Bukti dan angka hasil uji ada di `docs/evidence/README.md`.

## Daftar dokumen

| File | Isi |
|---|---|
| `REQUIREMENTS.md` | requirement fungsional, acceptance criteria AC-01…AC-09, DoD |
| `ARCHITECTURE.md` | layering, skema, kontrak API, format error |
| `DESIGN.md` | satu sumber token visual dan komponen UI |
| `RULES.md` | aturan keras pengembangan (MUST / MUST NOT) |
| `TASKS.md` | daftar task beserta statusnya |
| `PRD.md`, `docs/ASSIGNMENT.md` | konteks produk dan ketentuan tugas |
| `docs/VERIFICATION.md` | hasil verifikasi audit UAS (LOLOS / GAGAL / BELUM DIUJI) |
| `docs/evidence/` | bukti konkurensi, skrip demo, skrip serangan manual |

## Git

Branch stabil: `main`. Commit memakai Conventional Commits dan menyebut ID task
pada bagian body, misalnya `Refs: T-074`.
