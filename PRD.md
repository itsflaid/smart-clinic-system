# PRD.md — Smart Clinic System

> Product Requirements Document: **apa dan mengapa** dari sisi produk. Detail fungsional ada di `../REQUIREMENTS.md`, teknis di `../ARCHITECTURE.md`, visual di `DESIGN.md`.

## 1. Ringkasan

**Smart Clinic System** adalah aplikasi reservasi untuk klinik pratama. Pasien memilih dokter dan slot waktu sendiri; resepsionis mengelola jadwal, pasien, kunjungan, dan rekam medis dasar. Nilai utama produk: **jadwal yang tidak pernah bentrok**, sehingga satu slot dokter hanya pernah dimiliki satu pasien.

## 2. Masalah

- Pendaftaran manual (telepon/WhatsApp/datang langsung) membuat jadwal dokter sering bentrok dan pasien menunggu tanpa kepastian.
- Resepsionis mencatat di banyak tempat, sulit melihat ketersediaan dokter dan riwayat pasien.
- Saat banyak orang memesan jam yang sama, sistem yang lemah menghasilkan *double-booking*, yaitu kegagalan yang langsung terasa oleh pasien.

## 3. Tujuan dan non-tujuan

**Tujuan**
1. Pasien dapat membuat dan membatalkan janji sendiri tanpa menelepon.
2. Resepsionis melihat dan mengelola seluruh jadwal dalam satu tempat.
3. Tidak ada double-booking, bahkan pada permintaan serentak.
4. Rekam medis dasar tersimpan per kunjungan dan hanya bisa dibaca pemiliknya.

**Non-tujuan** (sengaja tidak dikerjakan): pembayaran, asuransi/BPJS, notifikasi, akun login dokter, cuti dokter, antrian real-time, multi-klinik.

## 4. Pengguna

| | Pasien | Resepsionis |
|---|---|---|
| Siapa | Warga yang ingin berobat; sering memakai ponsel | Staf klinik; bekerja di komputer sepanjang hari |
| Kebutuhan | Cepat memesan, jelas statusnya, tenang | Cepat memindai jadwal, mendaftarkan pasien walk-in, mengubah status |
| Rasa takut | Slot hilang saat konfirmasi; salah jam | Data salah, jadwal tumpang tindih |
| Desain | Longgar, ramah, mobile-first | Padat, tegas, desktop-first |

## 5. User story utama

| ID | Sebagai | Saya ingin | Agar | FR |
|---|---|---|---|---|
| US-01 | Pasien | mendaftar dan login | punya akun sendiri | FR-01, FR-02 |
| US-02 | Pasien | melihat dokter dan slot kosong per tanggal | memilih waktu yang cocok | FR-10, FR-20 |
| US-03 | Pasien | memesan slot dokter | mendapat kepastian jadwal | FR-30 |
| US-04 | Pasien | diberi tahu jelas jika slot baru saja diambil orang lain, lalu memilih ulang tanpa mengulang dari awal | tidak frustrasi | FR-32 |
| US-05 | Pasien | membatalkan janji (maks. 2 jam sebelumnya) | slot bisa dipakai orang lain | FR-41 |
| US-06 | Pasien | melihat riwayat janji dan rekam medis saya | mengetahui hasil kunjungan | FR-44, FR-52 |
| US-07 | Resepsionis | mengelola dokter dan jadwal mingguannya | slot sesuai jam praktik | FR-11, FR-12 |
| US-08 | Resepsionis | mendaftarkan pasien walk-in dan memesankan slotnya | semua pasien tercatat | FR-50, FR-30 |
| US-09 | Resepsionis | menandai janji selesai atau tidak hadir | status kunjungan akurat | FR-42 |
| US-10 | Resepsionis | mengisi rekam medis dasar | riwayat pasien tersimpan | FR-51 |

## 6. Alur utama

**Pasien:** daftar/login → pilih dokter → pilih tanggal → pilih slot → isi keluhan → konfirmasi → janji tersimpan.
Jika slot diambil orang lain (409): pesan jelas → daftar slot diperbarui otomatis → pasien memilih slot lain, dokter dan tanggal tetap.

**Resepsionis:** login → dashboard jadwal hari ini → (walk-in) cari/daftarkan pasien → pesan slot atas namanya → pada hari-H tandai Selesai/Tidak hadir → isi rekam medis.

## 7. Peta halaman

| Area | Halaman |
|---|---|
| Publik | Login, Registrasi |
| Pasien | Beranda, Cari dokter, Detail dokter + booking, Janji saya, Detail janji, Profil |
| Resepsionis | Dashboard, Janji temu, Buat janji, Pasien, Dokter (+ jadwal mingguan), Form rekam medis |
| Umum | 403, 404 |

Detail section, komponen, dan wireframe: `DESIGN.md` §4–§5.

## 8. Prioritas

1. **Wajib dan paling kritis (inti penilaian):** booking tanpa double-booking + pembuktian konkurensi.
2. **Wajib:** auth/role, dokter dan jadwal, slot, siklus status janji, pasien, rekam medis.
3. **Pendukung:** dashboard ringkasan, pencarian dan filter, kerapian UI.

Fokus waktu: **alur booking pasien** dan **dashboard resepsionis** (80% isi demo).

## 9. Ukuran keberhasilan

| Metrik | Target |
|---|---|
| Double-booking pada 50 permintaan serentak ke 1 slot | **0** (tepat 1 sukses, 49 ditolak 409) |
| Error 5xx pada tes serentak | 0 |
| Waktu respons booking (lokal, 50 paralel) | p95 < 500 ms |
| Kasus acceptance AC-01 s.d. AC-09 | Semuanya lolos |
| Alur pasien dari login sampai janji terkonfirmasi | ≤ 5 langkah layar |
| Demo di presentasi | Menunjukkan edge case, bukan hanya happy path |

## 10. Risiko dan mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Tes konkurensi tampak aman semu karena server single-process | Bukti lemah | Demo lewat Apache Laragon; cek waktu request tumpang tindih |
| AI menulis pola *check-then-insert* | Bocor race condition | Larangan eksplisit di `RULES.md` + tes AC-01 |
| Versi stack sangat baru (Laravel 13, Vite 8, TS 6) | Ketidakcocokan paket | Versi sudah diverifikasi; `npm ci` dan `composer.lock` mengunci |
| Waktu terbatas | Fitur tidak selesai | Prioritas §8; backend inti lebih dulu |
| Perbedaan zona waktu | Slot salah jam | Simpan UTC, hitung grid di WITA, tes khusus |

## 11. Rencana rilis

Mengikuti fase di `../TASKS.md`: setup → database → auth → dokter/slot → **booking inti** → siklus janji → pasien/rekam medis → frontend → demo. Backend lebih dulu; frontend mengikuti `DESIGN.md`.

## 12. Asumsi terbuka

- Slot tetap 30 menit dan satu klinik (REQUIREMENTS A1).
- Rekam medis diisi resepsionis karena dokter tidak punya akun.
- Menunggu konfirmasi dosen bila ada aturan tambahan (mis. batas teknologi frontend).
