# Bukti Konkurensi Booking

Bukti ini mendukung **AC-01**, **AC-02**, dan klaim inti tugas: integritas slot
dijaga oleh **unique index database**, bukan pengecekan aplikasi.

## Lingkungan

- API diserve through **Apache Laragon** (bukan `php artisan serve`, karena
  built-in server PHP memproses satu request per proses).
- Virtual host: `clinic-api.test`, document root `backend/public`.
- Karena file `hosts` Windows tidak bisa diubah dari sesi ini, request dikirim
  ke `http://127.0.0.1/api/v1` dengan header `Host: clinic-api.test`.
- Database lokal: MySQL 5.7.33 (Laragon). Skema tetap memakai generated column
  + named unique index InnoDB seperti spesifikasi MySQL 8.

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

## Hasil

### Dengan unique index — `concurrency-50.txt`

| Skenario | Hasil | Baris aktif di DB |
|---|---|---|
| A: 50 pasien, 1 dokter, 1 slot | `201=1`, `409=49` (`SLOT_TAKEN`), `5xx=0` | 1 |
| B: 1 pasien, 2 dokter, jam sama | `201=1`, `409=1` (`PATIENT_OVERLAP`), `5xx=0` | 1 |

Waktu pengiriman saling tumpang tindih: **49/50** request pada skenario A,
dengan total waktu tempuh paralel ~4,7 detik. Ini membuktikan request benar-
benar dieksekusi bersamaan, bukan antrean server tunggal.

### Tanpa unique index (kontras) — `concurrency-no-index-contrast.txt`

Opsi `--contrast` melepaskan dua foreign key dan dua unique index **hanya
selama proses berjalan**, lalu memulihkan keduanya di blok `finally`
(setelah baris duplikat hasil demo dibersihkan).

| Skenario | Hasil | Baris aktif di DB |
|---|---|---|
| A: 20 pasien, 1 dokter, 1 slot | `201=20`, `409=0`, `5xx=0` | **20** |
| B: 1 pasien, 2 dokter, jam sama | `201=2`, `409=0`, `5xx=0` | **2** |

Tanpa constraint, semua request "berhasil" dan menghasilkan booking ganda.
Dengan constraint, tepat satu yang menang dan sisanya ditolak 409 oleh MySQL.

> Status skema setelah run kontras diverifikasi: kedua unique index dan keempat
> foreign key kembali terpasang, tidak ada index pembantu yang tertinggal.
