# REQUIREMENTS.md — Smart Clinic System

> Sumber kebenaran untuk **apa** yang dibangun. Baca file ini sebelum menulis kode apa pun.
> Dokumen terkait: `ARCHITECTURE.md` (bagaimana), `RULES.md` (aturan main), `TASKS.md` (urutan kerja), `AGENTS.md` (panduan agen), `DESIGN.md` (UI/UX), `PRD.md` (produk), `docs/ASSIGNMENT.md` (ketentuan tugas).

## 1. Ringkasan

Sistem reservasi klinik pratama: pasien mendaftar dan memesan slot dokter, resepsionis mengelola jadwal, pasien, booking, dan rekam medis dasar.

Konteks: UAS Vibe Coding, kerja individu, Tema 1. Paradigma 70/30: AI mengerjakan scaffolding (70%), manusia memastikan fondasi rekayasa (30%).

**The 30% Hard Problem (fokus penilaian):** dua pasien memesan slot dokter yang sama pada milidetik yang sama. Sistem harus menerima tepat satu, menolak yang lain dengan error jelas, dan server tidak boleh macet.

## 2. Aktor

| Aktor | Akun login | Kemampuan |
|---|---|---|
| **Pasien** (`patient`) | Ya | Registrasi mandiri, lihat dokter dan slot, booking/batal milik sendiri, lihat riwayat dan rekam medis sendiri |
| **Resepsionis** (`receptionist`) | Ya | Kelola dokter dan jadwal, daftarkan pasien (walk-in), booking atas nama pasien, batal, tandai selesai/no-show, isi rekam medis |
| **Dokter** | Tidak | Hanya entitas data (dikelola resepsionis) |

## 3. Lingkup

**In scope:** registrasi/login, data dokter dan jadwal mingguan, pencarian slot, booking, pembatalan, siklus status appointment, data pasien, rekam medis dasar, penanganan konkurensi (30%).

**Out of scope:** asuransi/BPJS, pembayaran, notifikasi email/WhatsApp, akun login dokter, cuti/libur dokter, antrian real-time, upload file, multi-klinik.

## 4. Asumsi

- A1. Satu klinik, durasi slot tetap **30 menit** (`config/clinic.php`), grid menit `:00` dan `:30`.
- A2. Zona waktu klinik `Asia/Makassar` (WITA). Database dan API menyimpan UTC; tampilan di klien dalam WITA.
- A3. Booking hanya untuk slot masa depan, minimal 60 menit dari sekarang dan maksimal 30 hari ke depan (konfigurabel).
- A4. Pasien walk-in dibuat resepsionis tanpa akun (`patients.user_id` NULL).

## 5. Functional Requirements

### Auth & akses
- **FR-01** Pasien registrasi (nama, email, password, tanggal lahir, gender, telepon) → dibuat `user` + `patient` + nomor RM unik.
- **FR-02** Login/logout/`me` memakai token (Sanctum). Role menentukan akses endpoint.
- **FR-03** Pasien hanya boleh mengakses data miliknya; resepsionis mengakses semua.

### Dokter & jadwal
- **FR-10** Semua user terautentikasi melihat daftar dokter (filter spesialisasi) dan detail dokter. Pasien hanya melihat dokter aktif; resepsionis juga melihat dokter nonaktif agar bisa diaktifkan kembali.
- **FR-11** Resepsionis CRUD dokter (nonaktifkan, bukan hapus, jika sudah punya appointment).
- **FR-12** Resepsionis mengatur jadwal mingguan dokter: blok jam per hari (ISO 1–7), boleh lebih dari satu blok per hari, tidak boleh overlap, jam selaras grid 30 menit.

### Slot
- **FR-20** `GET /doctors/{id}/slots?date=` mengembalikan seluruh slot hari itu beserta `is_available`. Slot terisi, lampau, atau di luar horizon bernilai `false`.
- **FR-21** Ketersediaan bersifat **informatif**; jaminan akhir hanya dari constraint database saat booking.

### Booking
- **FR-30** Booking slot: `doctor_id`, `slot_start`, `reason` (opsional). Pasien: `patient_id` selalu diturunkan dari token. Resepsionis: wajib kirim `patient_id`.
- **FR-31** Slot harus valid: sesuai grid, berada dalam blok jadwal dokter, dokter aktif, memenuhi BR-03.
- **FR-32** Konflik slot → `409 SLOT_TAKEN`. Pasien sudah punya booking aktif di waktu yang sama → `409 PATIENT_OVERLAP`.
- **FR-33** Request ulang dari pasien yang sama untuk slot yang sama (double-click/retry) bersifat idempotent: mengembalikan booking yang sudah ada, bukan error.

### Siklus appointment
- **FR-40** Status: `BOOKED` → `COMPLETED` | `CANCELLED` | `NO_SHOW`. Status akhir tidak bisa berubah.
- **FR-41** Pasien membatalkan booking miliknya paling lambat 2 jam sebelum `slot_start`; resepsionis kapan saja. Pembatalan membebaskan slot.
- **FR-42** Resepsionis menandai `COMPLETED` atau `NO_SHOW` (`NO_SHOW` hanya setelah `slot_start`).
- **FR-43** Transisi status harus atomik; transisi dari status yang sudah berubah → `409 INVALID_STATE_TRANSITION`.
- **FR-44** Daftar appointment: pasien melihat miliknya; resepsionis melihat semua dengan filter tanggal, dokter, status, pasien.

- **FR-45** Tiap janji punya kode tampilan `JT-000000` yang diturunkan dari id (tanpa kolom baru) untuk membedakan janji antar pasien maupun riwayat satu pasien.
- **FR-46** Resepsionis melihat laporan harian, mingguan (Senin-Minggu), dan bulanan: total per status dan dokter, sumber booking, pasien baru, dan daftar janji; bisa diunduh CSV atau dicetak. Diagnosis tidak ikut.
- **FR-47** Resepsionis mencetak resume satu kunjungan (identitas pasien, dokter, dan isi rekam medis) untuk diserahkan ke pasien.
- **FR-48** Resepsionis menjadwal ulang janji `BOOKED` (dokter dan/atau slot). Aturan slot dan anti-bentrok sama dengan booking; kode janji tidak berubah.

### Pasien & rekam medis
- **FR-50** Resepsionis CRUD data pasien dan mencari (nama, no. RM, telepon). Pasien melihat/mengubah profil sendiri.
- **FR-51** Rekam medis dasar (keluhan, diagnosis, tindakan, catatan) per appointment, 1:1, hanya untuk appointment `COMPLETED`, ditulis resepsionis.
- **FR-52** Pasien hanya membaca rekam medis miliknya.

## 6. Business Rules

- **BR-01** Satu dokter + satu `slot_start` hanya boleh punya **satu** appointment aktif (status ≠ `CANCELLED`).
- **BR-02** Satu pasien + satu `slot_start` hanya boleh punya **satu** appointment aktif (lintas dokter).
- **BR-03** Booking: `slot_start ≥ now + 60 menit` dan `≤ now + 30 hari`.
- **BR-04** Pembatalan oleh pasien: `now ≤ slot_start − 2 jam`.
- **BR-05** Nomor RM unik, format `RM-000001` (diturunkan dari id pasien).
- **BR-06** Dokter nonaktif tidak bisa dibooking; booking lama tetap ada.

## 7. The 30% Hard Problem — Acceptance Criteria

| ID | Skenario | Hasil yang diwajibkan |
|---|---|---|
| **AC-01** | 50 pasien berbeda memesan dokter dan slot yang sama bersamaan | Tepat **1** `201`, **49** `409 SLOT_TAKEN`; DB berisi **1** appointment aktif untuk slot itu; tidak ada `5xx`; semua respons selesai < 5 detik |
| **AC-02** | 1 pasien memesan 2 dokter berbeda di jam yang sama bersamaan | Tepat 1 sukses, 1 `409 PATIENT_OVERLAP` |
| **AC-03** | Pasien A membatalkan, pasien B langsung memesan slot yang sama | B sukses `201` |
| **AC-04** | Pasien yang sama mengirim booking yang sama 2× bersamaan | Tepat 1 baris di DB; kedua respons sukses (201 dan 200), tanpa error |
| **AC-05** | Pembatalan dan penyelesaian pada appointment yang sama bersamaan | Satu sukses, satu `409 INVALID_STATE_TRANSITION`; status akhir konsisten |
| **AC-06** | Slot lampau, di luar grid, di luar jadwal, di luar horizon, dokter nonaktif | `422` dengan kode spesifik |
| **AC-07** | Pasien mengakses appointment/rekam medis pasien lain | `403` atau `404`, tanpa kebocoran data |
| **AC-08** | Tanpa token / token salah | `401` |
| **AC-09** | Error database tak terduga | `500` generik tanpa membocorkan SQL atau stack trace |

AC-01 s.d. AC-05 harus terbukti lewat tes otomatis dan skrip demo konkurensi (lihat `ARCHITECTURE.md` §9).

## 8. Non-Functional Requirements

- **NFR-01 Integritas:** jaminan BR-01/BR-02 berasal dari constraint database, bukan logika aplikasi.
- **NFR-02 Ketersediaan:** transaksi booking pendek; tidak ada lock yang ditahan saat menunggu proses lain.
- **NFR-03 Keamanan:** otorisasi per role + policy, validasi FormRequest, rate limiting login (5/menit per email+IP dan 30/menit per IP) dan booking (30/menit per user), CORS dibatasi ke origin klien, password di-hash, tidak ada SQL mentah dengan interpolasi.
- **NFR-04 Kinerja lokal:** p95 booking < 500 ms pada 50 request paralel di mesin dev.
- **NFR-05 Konsistensi API:** format sukses dan error seragam (`ARCHITECTURE.md` §6).
- **NFR-06 Kualitas:** Pint bersih, tes Pest hijau, tidak ada logika bisnis di controller.
- **NFR-07 Bahasa:** UI dan pesan error berbahasa Indonesia; kode, identifier, dan kode error berbahasa Inggris.

## 9. Matriks Edge Case

| Edge case | Penanganan |
|---|---|
| Dua request bersamaan, slot sama | Unique index `(doctor_id, slot_start, is_active)` → 409 |
| Satu pasien, dua dokter, jam sama | Unique index `(patient_id, slot_start, is_active)` → 409 |
| Slot dibatalkan lalu dipesan ulang | `is_active` NULL saat `CANCELLED` → tidak memblokir |
| Double-click/retry | Lookup booking sama milik pasien yang sama → idempotent |
| Cancel vs complete bersamaan | `UPDATE … WHERE status='BOOKED'`, cek affected rows |
| Pasien mengirim `patient_id` orang lain | Diabaikan; diturunkan dari token |
| Slot hasil tampilan sudah usang | Konflik tetap ditolak DB; klien refresh slot saat menerima `SLOT_TAKEN` |
| Perbedaan zona waktu | Simpan UTC, hitung grid di WITA |
| Deadlock/lock wait | `DB::transaction(..., attempts: 3)` hanya untuk deadlock; transaksi minimal |

## 10. Definition of Done (UAS)

- [x] Repo bersih, terdokumentasi, klien (Vue) dan REST API (Laravel) terpisah.
- [x] `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` (+ `AGENTS.md`; dokumen pendukung di `docs/`) ada di root repo.
- [x] AC-01 s.d. AC-09 lolos, dengan bukti output tes konkurensi.
- [x] Presentasi mendemonstrasikan **edge case dan beban ekstrem**, bukan happy path.
