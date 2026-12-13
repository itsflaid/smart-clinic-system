# Bukti Konkurensi Booking

Bukti ini mendukung **AC-01**, **AC-02**, dan klaim inti tugas: integritas slot
dijaga oleh **unique index database**, bukan pengecekan aplikasi.

## Lingkungan

- API disajikan lewat **Apache Laragon** (bukan `php artisan serve`, karena
  built-in server PHP memproses satu request per proses).
- Virtual host: `clinic-api.test`, document root `backend/public`.
- Karena file `hosts` Windows tidak bisa diubah dari sesi ini, request dikirim
  ke `http://127.0.0.1/api/v1` dengan header `Host: clinic-api.test`.
- PHP Apache: **8.4.24** (php-cgi, NTS) dengan **OPcache aktif**.
- `mod_fcgid`: `FcgidMaxProcesses 100`, `FcgidMaxProcessesPerClass 60`,
  `FcgidMinProcessesPerClass 0`. Kolam proses dihangatkan sebelum pengukuran
  agar puncak paralel tidak dibatasi waktu spawn php-cgi.
- Database lokal: **MySQL 5.7.33** (Laragon). Skema tetap memakai generated
  column + named unique index InnoDB seperti spesifikasi MySQL 8.

## Perintah

Skrip demo lengkap (happy path, double-click, cancel vs complete, lalu
konkurensi) tersedia di `docs/evidence/demo.ps1`. Jalankan dari root repo:

```powershell
powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1
powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1 -IncludeContrast
```

Untuk hanya menjalankan bukti konkurensinya:

```bash
cd backend
php artisan clinic:concurrency-test --requests=50 --scenario=both
php artisan clinic:concurrency-test --requests=20 --scenario=both --contrast
```

## Cara membaca bukti paralel

Sejak T-103, setiap respons membawa header `X-Trace-Start` dan `X-Trace-End`
yang diisi **di server** (middleware `TraceRequestTiming`). Command menghitung
puncak request yang benar-benar diproses bersamaan dari header itu, bukan dari
waktu kirim di sisi klien. Artinya angka puncak tidak bisa naik hanya karena
request disusun berurutan lalu diantrekan server.

## Hasil

### Dengan unique index — `concurrency-50.txt`

| Skenario | Hasil | Baris aktif di DB | Puncak paralel (server) | p95 |
|---|---|---|---|---|
| A: 50 pasien, 1 dokter, 1 slot | `201=1`, `409=49` (`SLOT_TAKEN`), `5xx=0` | 1 | **34** | 1329,3 ms |
| B: 1 pasien, 2 dokter, jam sama | `201=1`, `409=1` (`PATIENT_OVERLAP`), `5xx=0` | 1 | 2 | 73,2 ms |

Puncak 34 > 1 membuktikan server memproses banyak request secara bersamaan,
bukan antrean satu per satu. Tepat satu booking aktif yang tersimpan.

### Tanpa unique index (kontras) — `concurrency-no-index-contrast.txt`

Opsi `--contrast` melepaskan dua foreign key dan dua unique index **hanya
selama proses berjalan**, lalu memulihkan keduanya di blok `finally`
(setelah baris duplikat hasil demo dibersihkan).

| Skenario | Hasil | Baris aktif di DB | Puncak paralel (server) | p95 |
|---|---|---|---|---|
| A: 20 pasien, 1 dokter, 1 slot | `201=20`, `409=0`, `5xx=0` | **20** | 20 | 182,3 ms |
| B: 1 pasien, 2 dokter, jam sama | `201=2`, `409=0`, `5xx=0` | **2** | 2 | 77,9 ms |

Tanpa constraint, semua request "berhasil" dan menghasilkan booking ganda.
Dengan constraint, tepat satu yang menang dan sisanya ditolak 409 oleh MySQL.

> Status skema setelah run kontras diverifikasi lewat `information_schema`:
> kedua unique index (`appointments_doctor_slot_active_unique`,
> `appointments_patient_slot_active_unique`) dan keempat foreign key
> `appointments` kembali terpasang, tidak ada index pembantu yang tertinggal.

## NFR-04 (p95 < 500 ms) — belum terpenuhi

Pada 50 request paralel, p95 skenario A terukur **1329,3 ms** (puncak paralel
34). Bahkan setelah OPcache diaktifkan dan `config:cache` + `route:cache`
dipakai (lalu dibersihkan lagi), p95 tetap di atas 500 ms. Angka terbaik yang
pernah terukur dengan kolam 50 proses hangat adalah **±923 ms** dan puncak 50.

Penyebab utama adalah serialisasi insert pada unique index yang sama ditambah
kontensi CPU saat ±50 proses php-cgi berjalan bersamaan di mesin dev ini.
**Target NFR-04 tidak diubah**; perlu keputusan Fadil apakah target dilonggarkan,
perangkat keras/konfigurasi server dinaikkan, atau angka ini diterima sebagai
keterbatasan lingkungan dev.
