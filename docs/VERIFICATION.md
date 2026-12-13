# VERIFICATION.md — Hasil Verifikasi Audit UAS

> Dokumen ini mencatat **apa yang benar-benar dijalankan dan diamati** pada audit
> UAS, bukan apa yang seharusnya terjadi. Status hanya boleh tiga nilai:
>
> - **LOLOS** — ada bukti yang dijalankan pada sesi audit ini (perintah + keluaran,
>   nama tes, atau respons HTTP nyata).
> - **GAGAL** — dijalankan, hasilnya tidak memenuhi butir.
> - **BELUM DIUJI** — tidak ada bukti yang bisa dijalankan pada sesi ini.
>
> Ringkasan: **51 LOLOS, 1 GAGAL, 4 BELUM DIUJI**. Rincian dan alasan ada di
> bagian 12.

## 1. Metode dan lingkungan

| Aspek | Nilai saat audit |
|---|---|
| Tanggal | 13 Desember 2026 |
| Branch / HEAD | `feat/T-100-audit-uas` / `21e1104` (T-100…T-106) |
| Backend | Laravel 13.44.1, PHP CLI 8.4.13, PHP Apache 8.4.24 (NTS, php-cgi) |
| Frontend | Node 22, npm ci dari `package-lock.json`, Vitest 5.1.2 |
| Database | MySQL **5.7.33** (Laragon), dua DB: `clinic` dan `clinic_testing` |
| Serve API | Apache Laragon, vhost `clinic-api.test`; diakses `http://127.0.0.1/api/v1` + header `Host: clinic-api.test` |
| Zona waktu | Klinik `Asia/Makassar` (WITA), penyimpanan UTC |

Catatan lingkungan (di luar repo, tidak ikut di-commit):

- OPcache Apache diaktifkan agar pengukuran kinerja tidak didominasi kompilasi
  skrip (`php.ini.bak-openclinic` menyimpan berkas asli).
- `mod_fcgid` dinaikkan ke `FcgidMaxProcesses 100`,
  `FcgidMaxProcessesPerClass 60`, `FcgidMinProcessesPerClass 0`
  (`fcgid.conf.bak-openclinic` menyimpan berkas asli). Tanpa ini puncak paralel
  dibatasi waktu spawn php-cgi, bukan oleh aplikasi.
- `config:cache`/`route:cache` dipakai hanya saat mengukur, lalu dibersihkan.

## 2. Perintah wajib

| Perintah | Hasil yang diamati | Status |
|---|---|---|
| `composer lint:check` (backend) | `{"tool":"pint","result":"passed"}` | LOLOS |
| `composer test` (backend) | `tests: 91, passed: 91, assertions: 498` | LOLOS |
| `php artisan clinic:concurrency-test --requests=50 --scenario=both` | A: `201=1 409=49 5xx=0`, 1 baris aktif, puncak 13, p95 1531 ms; B: `201=1 409=1 5xx=0`, p95 66,1 ms | LOLOS (integritas) / **GAGAL** untuk NFR-04 |
| `npm ci` | selesai, hanya peringatan `npm audit` | LOLOS |
| `npm run lint` | `oxlint . --fix` + `eslint . --fix --cache` tanpa perubahan berkas | LOLOS |
| `npm run type-check` | `vue-tsc --build` tanpa error | LOLOS |
| `npm run test:unit -- --run` | `Test Files 14 passed (14)`, `Tests 75 passed (75)` | LOLOS |
| `npm run build` | `✓ built in 839ms` | LOLOS |
| `git status --short` | keluaran kosong (working tree bersih) | LOLOS |

Bukti konkurensi tersimpan di repo: `docs/evidence/concurrency-50.txt` dan
`docs/evidence/concurrency-no-index-contrast.txt`.

## 3. Ketentuan `docs/ASSIGNMENT.md` §8

| Butir | Bukti | Status |
|---|---|---|
| Repositori kode (klien & REST API) bersih, terdokumentasi, lolos tes The 30% Hard Problem | `git status` kosong; 91 tes Pest + 75 tes Vitest hijau; `docs/evidence/concurrency-50.txt` (1 baris menang, 49 × 409, 0 × 5xx) | LOLOS |
| Dokumen konteks Markdown di root: `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` | Keempat berkas ada di root bersama `AGENTS.md`, `PRD.md`, `DESIGN.md`; `ARCHITECTURE.md` §3 memuat pohon repo terbaru | LOLOS |
| Presentasi final mendemonstrasikan edge case / beban ekstrem, bukan happy path | Bahan demo ada dan berjalan (`docs/evidence/demo.ps1`, `docs/evidence/attacks.ps1 -IncludeContrast`), tetapi **penyampaian presentasi** tidak dapat dijalankan/diuji dari repo | BELUM DIUJI |

## 4. Functional Requirements (`REQUIREMENTS.md` §5)

| ID | Butir | Bukti | Status |
|---|---|---|---|
| FR-01 | Registrasi pasien → user + patient + nomor RM unik | `AuthTest`: "mendaftarkan pasien baru beserta nomor RM" | LOLOS |
| FR-02 | Login/logout/`me` dengan token; role menentukan akses | `AuthTest`: "login mengembalikan token dan profil pengguna", "me mengembalikan user…", "logout mencabut token…"; `RoleAccessTest` 3 tes | LOLOS |
| FR-03 | Pasien hanya data sendiri; resepsionis semua | `PolicyTest` 4 tes; `AppointmentLifecycleTest`: "membatasi detail appointment hanya untuk pemilik atau resepsionis (AC-07)" | LOLOS |
| FR-10 | Daftar dokter + filter spesialisasi; pasien hanya aktif, resepsionis termasuk nonaktif | `DoctorApiTest`: "menampilkan hanya dokter aktif dan bisa difilter spesialisasi", "menampilkan dokter nonaktif ke resepsionis…"; serangan manual: pasien tidak melihat dokter nonaktif | LOLOS |
| FR-11 | CRUD dokter; nonaktifkan bila sudah punya appointment | `DoctorApiTest`: "hanya resepsionis yang boleh membuat dan mengubah dokter", "menonaktifkan dokter, bukan menghapusnya (BR-06)" | LOLOS |
| FR-12 | Jadwal mingguan: blok per hari, boleh >1 blok, tanpa overlap, grid 30 menit | `DoctorApiTest`: "mengganti jadwal mingguan secara valid", "menolak jadwal yang overlap atau di luar grid 30 menit"; `ClinicConfigTest` grid | LOLOS |
| FR-20 | `GET /doctors/{id}/slots?date=` mengembalikan semua slot + `is_available` | `DoctorApiTest`: "menyediakan endpoint slot dengan status ketersediaan (FR-20)"; `SlotServiceTest`: "membagi blok jadwal menjadi grid 30 menit…" | LOLOS |
| FR-21 | Ketersediaan informatif; jaminan akhir dari constraint DB | `AppointmentIntegrityTest` (insert langsung ditolak unique index); kontras tanpa index: 20 baris aktif untuk 1 slot | LOLOS |
| FR-30 | Booking: `patient_id` pasien dari token, resepsionis wajib kirim | `BookingFlowTest`: "membuat booking dan menurunkan patient_id dari token", "mewajibkan patient_id untuk resepsionis"; serangan: `patient_id` body palsu diabaikan | LOLOS |
| FR-31 | Slot harus valid: grid, blok jadwal, dokter aktif, BR-03 | `SlotServiceTest` 4 tes validasi; serangan manual: di luar grid, ada detik, lampau, >30 hari, dokter nonaktif | LOLOS |
| FR-32 | Konflik → `409 SLOT_TAKEN`; pasien bentrok → `409 PATIENT_OVERLAP` | `BookingFlowTest` (AC-01, AC-02); run 50 request: 49 × `SLOT_TAKEN`, run B: `PATIENT_OVERLAP` | LOLOS |
| FR-33 | Booking sama 2× (retry/double-click) idempoten | `BookingFlowTest`: "mengembalikan 200 untuk booking yang sama dua kali (AC-04)"; `demo.ps1`: "Booking ulang (double-click) (200)", ID sama | LOLOS |
| FR-40 | Status `BOOKED → COMPLETED/CANCELLED/NO_SHOW`, status akhir tidak berubah | `AppointmentLifecycleTest`: "status akhir tidak bisa berubah lagi"; `Unit\EnumsTest` status akhir | LOLOS |
| FR-41 | Pasien batal ≤ 2 jam sebelum slot, resepsionis kapan saja, slot bebas | `AppointmentLifecycleTest`: "mengizinkan pasien membatalkan sebelum batas 2 jam…", "menolak pembatalan pasien setelah batas 2 jam…"; serangan manual: `CANCEL_WINDOW_PASSED` vs staf 200 | LOLOS |
| FR-42 | Resepsionis menandai `COMPLETED`/`NO_SHOW`; `NO_SHOW` hanya setelah `slot_start` | `AppointmentLifecycleTest`: "hanya resepsionis yang bisa menandai selesai (FR-42)", "no-show hanya setelah slot_start…" | LOLOS |
| FR-43 | Transisi atomik; dari status yang sudah berubah → `409 INVALID_STATE_TRANSITION` | `AppointmentLifecycleTest`: dua tes "AC-05: cancel dan complete bersamaan…"; `demo.ps1`: "Cancel janji selesai ditolak (409)" | LOLOS |
| FR-44 | Daftar janji: pasien miliknya; resepsionis semua + filter tanggal/dokter/status/pasien | `AppointmentLifecycleTest`: "memisahkan daftar appointment pasien dan resepsionis (FR-44)", "mendukung filter tanggal, dokter, status, dan pasien…"; serangan: daftar B tidak memuat janji A | LOLOS |
| FR-50 | Resepsionis CRUD/cari pasien; pasien lihat/ubah profil sendiri | `PatientMedicalRecordTest`: "resepsionis mencari pasien… (FR-50)", "resepsionis mendaftarkan pasien walk-in…", "pasien hanya melihat dan mengubah profilnya sendiri" | LOLOS |
| FR-51 | Rekam medis dasar per appointment, 1:1, hanya `COMPLETED`, ditulis resepsionis | `PatientMedicalRecordTest`: "hanya resepsionis yang boleh mengisi rekam medis, dan hanya untuk appointment selesai (FR-51)"; `SchemaTest` relasi 1:1 | LOLOS |
| FR-52 | Pasien hanya membaca rekam medis miliknya | `PatientMedicalRecordTest`: "membaca rekam medis hanya untuk pemilik atau resepsionis (FR-52/AC-07)", "riwayat rekam medis per pasien terpisah dan terotorisasi" | LOLOS |

## 5. Business Rules (`REQUIREMENTS.md` §6)

| ID | Butir | Bukti | Status |
|---|---|---|---|
| BR-01 | Satu dokter + satu `slot_start` = satu appointment aktif | `AppointmentIntegrityTest`: "menolak dua appointment aktif pada dokter dan slot yang sama (BR-01)"; unique index `appointments_doctor_slot_active_unique` terverifikasi di `information_schema`; 50 request → 1 baris | LOLOS |
| BR-02 | Satu pasien + satu `slot_start` = satu appointment aktif lintas dokter | `AppointmentIntegrityTest`: "menolak satu pasien memesan dua dokter pada jam yang sama (BR-02)"; unique index `appointments_patient_slot_active_unique`; skenario B | LOLOS |
| BR-03 | `slot_start ≥ now + 60 menit` dan `≤ now + 30 hari` | `SlotServiceTest`: "memilah slot lampau, terlalu cepat, dan terlalu jauh (AC-06)"; `BookingFlowTest`: "SLOT_TOO_SOON ketika kurang dari 60 menit"; serangan: `SLOT_IN_PAST`, `SLOT_TOO_FAR` | LOLOS |
| BR-04 | Pembatalan pasien hanya bila `now ≤ slot_start − 2 jam` | `AppointmentLifecycleTest`: "menolak pembatalan pasien setelah batas 2 jam, bukan resepsionis (BR-04)"; serangan manual dengan slot ±70 menit | LOLOS |
| BR-05 | Nomor RM unik format `RM-000001` | `SchemaTest`: "menurunkan nomor RM dari id pasien (BR-05)"; `AuthTest` registrasi | LOLOS |
| BR-06 | Dokter nonaktif tidak bisa dibooking, booking lama tetap ada | `DoctorApiTest`: "menonaktifkan dokter, bukan menghapusnya (BR-06)"; serangan manual: booking dokter nonaktif → `422 SLOT_INVALID`, booking lama tetap `BOOKED` | LOLOS |

## 6. Acceptance Criteria The 30% Hard Problem (`REQUIREMENTS.md` §7)

| ID | Bukti | Status |
|---|---|---|
| AC-01 | `BookingFlowTest`: "menolak slot yang sudah diambil pasien lain (AC-01)". `concurrency-50.txt`: A `201=1 409=49 422=0 5xx=0`, 1 baris aktif, total 1340,1 ms (seluruh respons < 5 detik). Run akhir: `201=1 409=49 5xx=0`, 1 baris aktif, total 2347 ms | LOLOS |
| AC-02 | `BookingFlowTest`: "menolak satu pasien di dua dokter pada jam sama (AC-02)"; `concurrency-50.txt` skenario B: `201=1 409=1 PATIENT_OVERLAP`, 1 baris | LOLOS |
| AC-03 | `BookingFlowTest`: "mengizinkan slot dipesan ulang setelah dibatalkan (AC-03)"; `demo.ps1`: cancel staf 200 → booking ulang 201 | LOLOS |
| AC-04 | `BookingFlowTest`: "mengembalikan 200 untuk booking yang sama dua kali (AC-04)"; `demo.ps1`: double-click 200, ID sama, satu baris | LOLOS |
| AC-05 | `AppointmentLifecycleTest`: "AC-05: cancel dan complete bersamaan hanya satu yang menang" + "urutan terbalik tetap menghasilkan satu pemenang"; `demo.ps1`: cancel setelah `COMPLETED` → 409 | LOLOS |
| AC-06 | `BookingFlowTest`: "mengembalikan kode spesifik untuk slot tidak valid (AC-06)"; `SlotServiceTest` 3 tes; serangan manual: `SLOT_INVALID` (grid/detik), `SLOT_IN_PAST`, `SLOT_TOO_FAR`, `VALIDATION_ERROR` (sampah) | LOLOS |
| AC-07 | `PolicyTest` + `AppointmentLifecycleTest` + `PatientMedicalRecordTest` (AC-07); serangan manual: baca/batal/rekam medis pasien lain → 403/403/404 tanpa kebocoran | LOLOS |
| AC-08 | `AuthTest`: "menolak akses tanpa token (AC-08)"; `RoleAccessTest`: "menolak permintaan tanpa token sebelum memeriksa role (AC-08)"; serangan: token setelah logout → 401 | LOLOS |
| AC-09 | `ApiBaselineTest`: "menyembunyikan detail error tak terduga (AC-09)" — 500 generik tanpa SQL/stack trace | LOLOS |

## 7. Non-Functional Requirements (`REQUIREMENTS.md` §8)

| ID | Bukti | Status |
|---|---|---|
| NFR-01 Integritas | Jaminan BR-01/BR-02 berasal dari unique index, ditunjukkan dua arah: dengan index 1 baris menang, tanpa index (`--contrast`) 20 baris pada slot yang sama | LOLOS |
| NFR-02 Ketersediaan | Transaksi booking pendek + insert langsung (tanpa check-then-insert); 50 request paralel: puncak 13–34 diproses bersamaan, 0 × 5xx, tidak ada request menggantung | LOLOS |
| NFR-03 Keamanan | `RoleAccessTest` (login 5/menit per akun+IP, 30/menit per IP), `BookingRateLimitTest` (30/menit per user), `PolicyTest`; CORS `allowed_origins` dari `CORS_ALLOWED_ORIGINS`; password di-hash (`Hash::check`). Tidak ada SQL mentah berinterpolasi di kode aplikasi — hanya di command dev `clinic:concurrency-test`, dan nama index/kolom diambil dari `information_schema`, bukan input pengguna | LOLOS |
| NFR-04 Kinerja lokal: p95 booking < 500 ms pada 50 request paralel | **GAGAL**. p95 1329,3 ms (`concurrency-50.txt`, puncak 34) dan 1531 ms (run akhir, puncak 13). Angka terbaik yang pernah terukur dengan kolam 50 proses hangat: 922,7 ms. Target **tidak diubah**; lihat bagian 12 | **GAGAL** |
| NFR-05 Konsistensi API | `ApiBaselineTest` 6 tes (404/401/422/500 seragam, `DomainException` → status+kode); `client.spec.ts` memetakan error backend ke `ApiError` | LOLOS |
| NFR-06 Kualitas | Pint `passed`; 91 tes Pest hijau; 75 tes Vitest hijau; logika bisnis di `app/Services` (controller hanya memanggil service) | LOLOS |
| NFR-07 Bahasa | `LocalizationTest` 2 tes (pesan validasi Indonesia); `errors.spec.ts`: "mengembalikan pesan Indonesia untuk kode dikenal"; label UI berbahasa Indonesia (`ui.spec.ts` status, `shells.spec.ts`) | LOLOS |

## 8. Definition of Done (`REQUIREMENTS.md` §10)

| Butir | Bukti | Status |
|---|---|---|
| Repo bersih, terdokumentasi, klien (Vue) dan REST API (Laravel) terpisah | `git status` kosong; `frontend/` dan `backend/` terpisah; `npm run build` sukses | LOLOS |
| Empat dokumen konteks di root (+ `AGENTS.md`, dokumen pendukung di `docs/`) | Berkas ada; pohon repo `ARCHITECTURE.md` §3 sesuai isi sebenarnya | LOLOS |
| AC-01 s.d. AC-09 lolos dengan bukti output tes konkurensi | Bagian 6 semuanya LOLOS; bukti di `docs/evidence/` | LOLOS |
| Presentasi mendemonstrasikan edge case dan beban ekstrem | Bahan demo edge case berjalan (`demo.ps1` dan `attacks.ps1 -IncludeContrast`), tetapi sesi presentasi tidak dapat dijalankan dalam audit ini | BELUM DIUJI |

## 9. Di luar lingkup (`REQUIREMENTS.md` §3)

Pencarian fitur terlarang pada `backend/app`, `backend/routes`, `backend/database`,
dan `frontend/src` (kata kunci: insurance/asuransi/BPJS, payment/pembayaran,
notification/notifikasi/WhatsApp/mail, upload, multi-clinic, cuti/leave):
**tidak ada hasil**.

| Butir | Status |
|---|---|
| Asuransi / BPJS | LOLOS (tidak ada) |
| Pembayaran | LOLOS (tidak ada) |
| Notifikasi email / WhatsApp | LOLOS (tidak ada) |
| Akun login dokter | LOLOS (tidak ada; dokter hanya entitas data) |
| Cuti / libur dokter | LOLOS (tidak ada) |
| Antrian real-time | LOLOS (tidak ada) |
| Upload file / multi-klinik | LOLOS (tidak ada) |

## 10. Serangan manual lewat Apache

Skrip: `docs/evidence/attacks.ps1` (dijalankan dengan
`powershell -ExecutionPolicy Bypass -File docs\evidence\attacks.ps1`).
API diakses lewat Apache (`Host: clinic-api.test`), bukan `artisan serve`.
Hasil akhir skrip: `Selesai. Kegagalan: 0`.

| Serangan | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|
| Momen sama dikirim dengan offset `Z`, `+08:00`, `+09:00`, tanpa offset | Tiga varian berikutnya ditolak | `201` lalu `409 SLOT_TAKEN` ×3 | LOLOS |
| `slot_start` sampah (`bukan-waktu`) | 422 validasi | `422 VALIDATION_ERROR` | LOLOS |
| Menit di luar grid (10:15 WITA) | 422 kode slot | `422 SLOT_INVALID` | LOLOS |
| `slot_start` dengan detik (`02:00:30Z`) | 422 kode slot | `422 SLOT_INVALID` | LOLOS |
| Slot masa lalu | 422 kode slot | `422 SLOT_IN_PAST` | LOLOS |
| Lebih dari 30 hari | 422 kode slot | `422 SLOT_TOO_FAR` | LOLOS |
| Pasien B membaca janji pasien A | 403/404 | `403 FORBIDDEN` | LOLOS |
| Pasien B membatalkan janji pasien A | 403/404 | `403 FORBIDDEN` | LOLOS |
| Pasien B membuka rekam medis janji A | 403/404 | `404 NOT_FOUND` | LOLOS |
| Daftar janji B memuat janji A? | Tidak bocor | 0 baris milik A | LOLOS |
| Pasien C mengirim `patient_id` milik B | Diabaikan, disimpan milik C | `patient_id` tersimpan = C | LOLOS |
| Pasien memanggil `GET /patients`, `POST /doctors`, `PATCH .../complete` | 403 | `403 FORBIDDEN` ×3 | LOLOS |
| Pasien batal < 2 jam sebelum slot | 422 kode jendela | `422 CANCEL_WINDOW_PASSED` | LOLOS |
| Resepsionis batal < 2 jam | Boleh | `200` | LOLOS |
| Request tanpa token | 401 | `401 UNAUTHENTICATED` | LOLOS |
| Token dipakai setelah logout | 401 | `401 UNAUTHENTICATED` | LOLOS |
| Nonaktifkan dokter: terlihat staf, sembunyi dari pasien, tidak bisa dibooking | Staf melihat, pasien tidak, booking ditolak | 200 / tersembunyi / `422 SLOT_INVALID` | LOLOS |
| Aktifkan kembali dokter | Boleh | `200` | LOLOS |
| Ganti jadwal dokter yang sudah punya booking | Booking lama tetap `BOOKED`, slot lama hilang, booking baru di slot itu ditolak | `BOOKED` tetap; slot tidak ada di `slots`; `422 SLOT_INVALID` | LOLOS |

Skrip `docs/evidence/demo.ps1 -IncludeContrast` juga dijalankan penuh: happy
path, double-click, cancel vs complete, 20 request tanpa index (20 baris aktif),
lalu pemulihan index/FK. Verifikasi `information_schema` setelah run: dua unique
index (`appointments_doctor_slot_active_unique`,
`appointments_patient_slot_active_unique`) dan empat foreign key `appointments`
kembali terpasang.

## 11. Alur UI end-to-end di browser

| Alur | Alasan status | Status |
|---|---|---|
| Pasien: registrasi → login → pilih dokter → pilih slot → booking → batal | Tidak ada otomatisasi browser pada sesi audit ini; perilaku view-nya tercakup tes jsdom, tetapi klik nyata di browser tidak dijalankan | BELUM DIUJI |
| Resepsionis: login → kelola dokter/jadwal → daftarkan pasien → booking → selesai → rekam medis | Sama seperti di atas; tes jsdom `views/receptionist/__tests__/flow.spec.ts` (14 tes) menutup perilaku komponen, bukan alur browser nyata | BELUM DIUJI |

Sebagai pengganti sementara, bukti UI berasal dari Vitest (75 tes / 14 berkas),
termasuk `flow.spec.ts` pasien (pilih dokter → booking → `SLOT_TAKEN` → batal)
dan resepsionis (buat janji, ubah jadwal, tandai selesai, isi rekam medis,
panel riwayat). Tes itu **tidak** membuktikan render nyata, CSS, atau
`npm run dev` di browser.

## 12. Temuan dan keputusan terbuka

1. **NFR-04 masih GAGAL, tetapi bukan angka dari slide dosen.** Slide hanya
   menuntut penolakan pemesanan kedua "**tanpa membuat server macet**"
   (`docs/ASSIGNMENT.md` §5); angka p95 < 500 ms dan "semua respons < 5 detik"
   adalah kriteria yang kita tulis sendiri di `REQUIREMENTS.md` §7–§8.
   Kenyataannya: AC-01 (termasuk batas 5 detik) **lolos** — 50 respons selesai
   dalam 1,3–2,3 detik dan 0 × 5xx — sedangkan NFR-04 yang lebih ketat tidak.
   Terukur p95 1329,3 ms (bukti repo) dan 1531 ms (run akhir); terbaik dengan
   kolam 50 proses hangat 922,7 ms. Penyebab: serialisasi insert pada unique
   index yang sama + kontensi CPU saat puluhan php-cgi aktif di mesin dev.
   Target **tidak diubah tanpa izin**; pilihan: pertahankan sebagai keterbatasan
   lingkungan (dan sajikan AC-01 sebagai kriteria penilaian), longgarkan target,
   atau naikkan kapasitas server.
2. **Presentasi final BELUM DIUJI.** Bahan demo berjalan, tetapi sesi
   presentasi tidak terjadi dalam audit ini. `docs/ASSIGNMENT.md` §8 sengaja
   dibiarkan belum dicentang; `REQUIREMENTS.md` §10 masih menandai butir ini
   `[x]` dari perencanaan sebelumnya — Fadil perlu memutuskan setelah presentasi.
3. **MySQL lokal 5.7.33, bukan 8.** Skema tetap memakai generated column +
   named unique index InnoDB dan seluruh tes hijau, tetapi versi ini berbeda
   dari yang tertulis di dokumen. Tidak diubah karena mengganti server di luar
   lingkup audit.
4. **`docs/Final_Project_pptx.pdf` dihapus sengaja oleh pemilik repo.** Rujukan
   ke berkas itu sudah dihapus dari `docs/ASSIGNMENT.md` dan tidak perlu
   dikembalikan; isi ketentuan tetap ada sebagai salinan teks.
5. **Perubahan jadwal dokter tidak membatalkan booking lama.** Booking yang
   sudah ada tetap `BOOKED` walau slotnya tidak lagi ada di jadwal baru, dan
   booking baru di slot itu ditolak `SLOT_INVALID`. Ini perilaku yang
   dipertahankan (data historis tidak hilang), tetapi belum tertulis eksplisit
   di REQUIREMENTS — perlu keputusan apakah akan didokumentasikan sebagai aturan.
6. **Tuning lingkungan di luar repo.** OPcache dan `mod_fcgid` diubah agar
   pengukuran paralel adil; berkas asli disimpan sebagai `*.bak-openclinic`.
   Angka kinerja di dokumen ini bergantung pada tuning tersebut.
