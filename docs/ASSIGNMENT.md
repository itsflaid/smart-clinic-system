# ASSIGNMENT.md — Ketentuan Tugas (UAS Vibe Coding)

> Disalin dari slide dosen **“Vibe Coding Final Project: Orchestrating the Future”** (Level Basic: Rekayasa Perangkat Lunak). Arsip aslinya: `docs/Final_Project_pptx.pdf`. Jika ada selisih, **slide asli yang berlaku**.

## 1. Aturan umum

- **Kerja individu** (bukan kelompok).
- **Tema diundi acak oleh dosen.** Tema kita: **Tema 1, Sistem Reservasi Klinik Pratama (Smart Clinic System)**.
- Langkah pertama yang diminta: tulis `REQUIREMENTS.md`.
- Moto: *“Stop coding like a machine. Start orchestrating like an architect.”*

## 2. Paradigma 70/30: menghindari “Demo-Quality Trap”

| Bagian | Isi |
|---|---|
| **70%, domain AI** (scaffolding & boilerplate) | Kode dasar CRUD, setup framework, UI cepat, endpoint standar. AI bisa membangun ini dalam hitungan menit dan terlihat sempurna di permukaan. |
| **30%, domain manusia** (the engineering foundation) | Transaksi ACID, security & otorisasi, penanganan race condition, arsitektur sistem, edge case. **Ini area evaluasi utama**; tanpa 30% ini sistem runtuh saat diuji di dunia nyata (*house of cards*). |

> “AI membantu Anda mengetik lebih cepat, namun Anda yang bertanggung jawab atas integritas sistem.” — *Beyond Vibe Coding*

## 3. Arsitektur wajib: 3-Tier (untuk semua tema)

| Tier | Isi |
|---|---|
| Klien App (Vue / React / Mobile) | Antarmuka pengguna (UI/UX), validasi frontend, manajemen status (state) |
| Logika bisnis (MVC REST API) | Controller untuk routing, Model untuk struktur, penegakan aturan bisnis, pengendalian keamanan |
| Relational database | Integritas data, eksekusi transaksi ACID, query optimal |

## 4. The Markdown Context Engine

Dokumen bukan sekadar tugas, melainkan “otak” untuk AI. Wajib ada di **root repository**:

| File | Isi |
|---|---|
| `REQUIREMENTS.md` | Aturan bisnis, spesifikasi fungsional, dan skenario |
| `ARCHITECTURE.md` | Definisi 3-Tier, skema database (ERD), dan aliran data |
| `RULES.md` | Standar clean code, aturan ACID, penamaan, dan konvensi spesifik |
| `TASKS.md` | Papan Kanban step-by-step untuk memandu eksekusi AI |

Kunci utama: tanpa konteks Markdown yang solid, AI akan berhalusinasi dan menghasilkan kode yang rapuh.

## 5. Tema kita: Tema 1, Smart Clinic System

- **Bisnis:** pendaftaran pasien, rekam medis dasar, dan alokasi jadwal dokter.
- **Fitur wajib:** klien app untuk **Pasien & Resepsionis**, **REST API** untuk verifikasi jadwal, **database relasional**.

**The 30% Hard Problem**
- **Fokus:** integritas jadwal dan *double-booking*.
- **Tantangan ekstrem:** apa yang terjadi jika dua pasien mencoba memesan slot waktu dokter yang sama persis (misal 10:00 pagi) pada milidetik yang sama?
- **Solusi yang dicari:** implementasi *database locking* atau transaksi ACID yang secara absolut menolak pemesanan kedua, mengembalikan pesan error yang jelas, **tanpa membuat server macet**.

## 6. Tema lain (untuk konteks)

| Tema | Fokus 30% | Tantangan ekstrem |
|---|---|---|
| 2. Event & Tiket Kampus | Overselling kapasitas (konkurensi tinggi) | Sisa 5 tiket, 100 mahasiswa klik “Klaim” bersamaan; kapasitas tak boleh jadi −95 |
| 3. Inventaris & Kasir Koperasi | Integritas transaksi multi-item & rollback | Barang ke-4 dari 5 habis di tengah checkout karena dibeli via sistem online; harus *all-or-nothing* |
| 4. Helpdesk & Pengaduan Layanan | Race condition status & jejak audit | Dua teknisi mengubah tiket yang sama bersamaan; cegah *lost update anomaly* |
| 5. Kuota & Bimbingan Tugas Akhir | Batas limitasi absolut | Kuota dosen 5, sudah 4, tiga mahasiswa mendaftar bersamaan; persetujuan ke-6 harus diblokir |

**Matriks diagnostik:** semua tema diatur setara tingkat kesulitannya. Tema 1 = konflik jadwal (waktu), rollback ACID tunggal (slot), validasi edge case *double-booking*.

## 7. Alur kerja Vibe Coding

Siklus kolaborasi manusia-AI, **berulang per fitur, bukan di akhir proyek** (*fail fast, fix faster*):

1. **Rancang konteks:** tulis instruksi tajam di Markdown (`TASKS.md`, `RULES.md`).
2. **Generate code:** AI merakit 70% fondasi (boilerplate, struktur MVC).
3. **Review & solve:** pengembang menguji dan memecahkan The 30% Hard Problem; tanggung jawab akhir di tangan pengembang.
4. **Integrasi & validasi:** pastikan komponen berfungsi end-to-end.

## 8. Final deliverables

- [ ] **Repositori kode (klien & REST API):** bersih, terdokumentasi, lolos tes The 30% Hard Problem.
- [ ] **Dokumen konteks (Markdown):** `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` di root repository.
- [ ] **Presentasi final:** mendemonstrasikan aplikasi **bukan** di *happy path*, melainkan bagaimana sistem menangani **edge case / beban ekstrem**.

## 9. Pemetaan ke proyek ini

| Ketentuan | Dipenuhi oleh |
|---|---|
| 3-Tier terpisah | `frontend/` (Vue) → `backend/` (Laravel REST API) → MySQL; `ARCHITECTURE.md` §1 |
| ACID + tolak pemesanan kedua + tanpa macet | Unique index berbasis generated column, insert langsung, transaksi pendek; `ARCHITECTURE.md` §4 dan §7 |
| Pesan error jelas | `409 SLOT_TAKEN` + pesan Indonesia; `ARCHITECTURE.md` §6 |
| Empat dokumen konteks di root | `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` |
| Lolos tes 30% | AC-01 s.d. AC-09; tes Pest + `clinic:concurrency-test`; `REQUIREMENTS.md` §7 |
| Demo edge case | Skrip demo di `TASKS.md` T-081 |
