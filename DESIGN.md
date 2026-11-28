# DESIGN.md — Smart Clinic (tema: Soft Friendly)

> Sumber kebenaran UI/UX. Dipakai bersama `REQUIREMENTS.md` (fitur) dan `RULES.md` §7 (aturan kode Vue). **Semua warna, ukuran, dan radius wajib lewat token di bawah**; dilarang hex/px liar di komponen.

## 1. Arah desain

**Soft Friendly:** hijau sage yang menenangkan, permukaan hampir putih, sudut membulat, tipografi bulat dan ramah. Tujuannya membuat pasien yang gugup merasa aman, tanpa kehilangan kesan serius sebuah klinik.

Prinsip:
1. **Tenang dulu, informatif kemudian.** Satu aksi utama per layar, sisanya diam.
2. **Satu pengguna, satu tugas.** Pasien longgar dan ringan; resepsionis padat dan cepat dipindai (lihat §8 Kepadatan).
3. **Error itu petunjuk, bukan hukuman.** Selalu jelaskan apa yang terjadi dan apa langkah berikutnya.
4. **Status tidak hanya warna.** Setiap status punya teks; warna hanya penguat.
5. **Satu hal yang diingat:** kartu dan slot yang membulat besar. Sisanya sengaja polos, tanpa dekorasi tambahan.

## 2. Token

### 2.1 Warna

| Token Tailwind | Hex | Fungsi |
|---|---|---|
| `canvas` | `#F3F6F0` | Latar halaman |
| `surface` | `#FFFFFD` | Kartu, input, dialog |
| `ink` | `#26362B` | Teks utama |
| `mute` | `#5C6B60` | Teks sekunder (lolos AA di atas `canvas`) |
| `line` | `#DFE7D9` | Garis dan border lembut |
| `line-strong` | `#CBD6C3` | Border tabel/kepadatan tinggi, fokus input |
| `primary` | `#46745A` | Tombol utama, slot terpilih, link |
| `primary-hover` | `#3B6249` | Hover/active tombol utama |
| `on-primary` | `#FFFFFF` | Teks di atas `primary` |
| `soft` | `#E3EDDD` | Latar lembut: ringkasan, chip, hover baris |
| `warn` | `#B45309` | Peringatan (mis. slot baru diambil) |
| `danger` | `#B42318` | Aksi destruktif (batalkan) |

**Warna status janji temu** (selalu dipasangkan dengan teks):

| Status (API) | Label UI | Token | Hex |
|---|---|---|---|
| `BOOKED` | Dipesan | `status-booked` | `#2563EB` |
| `COMPLETED` | Selesai | `status-done` | `#15803D` |
| `CANCELLED` | Dibatalkan | `status-cancel` | `#5B6472` |
| `NO_SHOW` | Tidak hadir | `status-noshow` | `#C2410C` |

Latar badge = warna status 13% opasitas di atas `surface`. **Slot terisi** memakai abu dengan teks dicoret, bukan merah, supaya tidak terbaca sebagai error.

> Catatan: `mute` dan `status-cancel` sedikit lebih gelap dari versi pratinjau agar lolos kontras AA (≥ 4.5:1).

### 2.2 Tipografi

- **Font:** Nunito Variable, di-bundle lewat `@fontsource-variable/nunito` (bukan CDN, supaya demo aman tanpa internet). Fallback: `ui-sans-serif, system-ui, sans-serif`.
- Angka waktu/slot memakai `tabular-nums`.

| Peran | Ukuran / line-height | Bobot |
|---|---|---|
| Judul halaman | 24 / 32 | 800, tracking −0.01em |
| Judul seksi / kartu | 17 / 24 | 700 |
| Teks isi (default) | 15 / 24 | 400 |
| Teks kecil / bantu | 13 / 20 | 400–600 |
| Badge, caption | 12 / 16 | 700 |
| Angka statistik | 28 / 32 | 800 |

Panjang baris teks isi maksimal ±70 karakter. Label memakai sentence case, **bukan** huruf kapital semua.

### 2.3 Bentuk, jarak, bayangan

- **Radius:** `card` 20px, `control` 16px (input, tombol, slot), `chip` penuh (badge, pill). Pada kepadatan *compact* kontrol turun ke 12px.
- **Spacing:** basis 4px; pakai skala Tailwind (`1`=4px, `2`, `3`, `4`, `6`, `8`).
- **Bayangan:** hanya satu: `shadow-card` = `0 6px 18px rgb(70 116 90 / 0.10)`, untuk kartu dan dialog. Elemen lain tanpa bayangan.
- **Garis fokus:** `outline 2px primary`, offset 2px, di semua elemen interaktif.
- **Ikon:** Lucide (`lucide-vue-next`), 20px, stroke 1.75, warna mengikuti teks.

### 2.4 Pemasangan ke Tailwind v4 (`src/assets/main.css`)

_Sudah diterapkan di `frontend/src/assets/main.css`; blok di bawah adalah rujukannya._

```css
@import 'tailwindcss';
@import '@fontsource-variable/nunito';

@theme {
  --font-sans: 'Nunito Variable', ui-sans-serif, system-ui, sans-serif;

  --color-canvas: #f3f6f0;
  --color-surface: #fffffd;
  --color-ink: #26362b;
  --color-mute: #5c6b60;
  --color-line: #dfe7d9;
  --color-line-strong: #cbd6c3;
  --color-primary: #46745a;
  --color-primary-hover: #3b6249;
  --color-on-primary: #ffffff;
  --color-soft: #e3eddd;
  --color-warn: #b45309;
  --color-danger: #b42318;
  --color-status-booked: #2563eb;
  --color-status-done: #15803d;
  --color-status-cancel: #5b6472;
  --color-status-noshow: #c2410c;

  --radius-card: 20px;
  --radius-control: 16px;
  --shadow-card: 0 6px 18px rgb(70 116 90 / 0.1);
}

@layer base {
  body { @apply bg-canvas font-sans text-[15px] leading-6 text-ink antialiased; }
  :focus-visible { outline: 2px solid var(--color-primary); outline-offset: 2px; }
}
```

Utilitas yang dihasilkan: `bg-canvas`, `bg-surface`, `text-ink`, `text-mute`, `border-line`, `bg-primary`, `text-on-primary`, `bg-soft`, `rounded-card`, `rounded-control`, `shadow-card`, dst.

## 3. Komponen

Tidak memakai pustaka UI eksternal (tanpa shadcn-vue/PrimeVue) agar bebas risiko kompatibilitas dengan versi terbaru Vue/Vite/Tailwind dan token terkendali penuh. Komponen dasar ditulis sendiri di `src/components/ui/`, komponen domain di `src/components/`.

| Komponen | Varian dan state wajib |
|---|---|
| `BaseButton` | `primary` / `secondary` (border `line-strong`) / `ghost` / `danger`; ukuran `md` (tinggi 44px) dan `sm` (36px); state hover, active, disabled, **loading** (spinner, tombol dinonaktifkan) |
| `BaseInput`, `BaseSelect`, `BaseTextarea` | label di atas, teks bantu, error (border `danger` + pesan + `aria-describedby`), disabled |
| `StatusBadge` | 4 status di §2.1, selalu ikon kecil + teks |
| `DoctorCard` | avatar inisial (`soft`), nama, spesialisasi, penanda “Praktik hari ini”, aksi “Pilih dokter” |
| `DayStrip` | 7 tombol hari (tab), terpilih = `primary`; hari tanpa jadwal dinonaktifkan |
| `SlotPicker` | grid slot: **tersedia**, **terpilih**, **terisi** (dicoret, disabled), **tidak tersedia** (lampau/di luar horizon). Pola `radiogroup`, navigasi panah, `aria-label` “10:00, tersedia” / “11:00, sudah terisi”. Kolom: 3 (<380px), 4 (default), 6 (≥ md) |
| `AppointmentCard` | tanggal besar, jam, dokter, badge, aksi sesuai status dan role |
| `DataTable` | header lengket berlatar `soft`, garis `line-strong`, baris hover `soft`; di mobile berubah jadi daftar kartu |
| `ConfirmDialog` | judul + konsekuensi yang jelas, tombol aksi diberi nama persis aksinya (mis. “Batalkan janji”), fokus awal pada tombol aman |
| `ToastHost` | `success` / `info` / `warning` / `error`; `aria-live="polite"`; hilang otomatis 5 detik (error 8 detik) |
| `Skeleton`, `EmptyState`, `ErrorState` | lihat §6 |
| `AppShell` | dua varian: `PatientShell`, `ReceptionistShell` (§5) |

## 4. Halaman dan section

### Publik
- **Login:** kartu terpusat, logo teks, email, password, tombol “Masuk”, tautan “Daftar sebagai pasien”.
- **Registrasi pasien:** nama, email, password, tanggal lahir, jenis kelamin, telepon.

### Pasien
| Halaman | Section |
|---|---|
| Beranda | sapaan, kartu “Janji terdekat”, tombol utama “Buat janji”, daftar dokter praktik hari ini |
| Cari dokter | filter spesialisasi, daftar `DoctorCard` |
| Detail dokter + booking | profil dokter, `DayStrip`, `SlotPicker`, ringkasan (`soft`), keluhan opsional, tombol “Konfirmasi janji” |
| Janji saya | tab “Akan datang” / “Riwayat”, `AppointmentCard`, aksi batal |
| Detail janji | info lengkap, status, rekam medis (jika `COMPLETED`) |
| Profil | data diri, ubah profil, keluar |

### Resepsionis
| Halaman | Section |
|---|---|
| Dashboard | 4 kartu angka (hari ini, selesai, batal, tidak hadir), jadwal hari ini per dokter |
| Janji temu | filter (tanggal, dokter, status, pasien), `DataTable`, aksi “Tandai selesai” / “Tidak hadir” / “Batalkan” |
| Buat janji | cari pasien → pilih dokter → slot → konfirmasi |
| Pasien | pencarian, tambah/ubah, riwayat per pasien |
| Dokter | daftar, tambah/ubah, editor jadwal mingguan |
| Rekam medis | form: keluhan, diagnosis, tindakan, catatan |

Halaman umum: 403 dan 404 dengan satu tombol kembali.

## 5. Layout dan navigasi

**Pasien (mobile-first):**
- Mobile: `bottom tab bar` 4 item (Beranda, Dokter, Janji, Profil), konten satu kolom, padding 16px.
- Desktop (≥ lg): top bar dengan menu yang sama, konten maksimal 960px, di tengah.

**Resepsionis (desktop-first, tetap bisa di tablet/mobile):**
- ≥ lg: sidebar kiri 240px (Dashboard, Janji temu, Buat janji, Pasien, Dokter), konten fluid maksimal 1280px.
- < lg: top bar + drawer.

Wireframe halaman booking (mobile):

```
┌──────────────────────────┐
│ ‹  Buat janji            │
├──────────────────────────┤
│ (AP) dr. Alya Pratama    │
│      Penyakit Dalam      │
├──────────────────────────┤
│ Sen Sel Rab Kam Jum Sab  │  ← DayStrip
│  30  [1]  2   3   4   5  │
├──────────────────────────┤
│ [09:00] 09:30̶ [10:00]…   │  ← SlotPicker
├──────────────────────────┤
│ Selasa, 1 Des, 10:00 WITA│  ← ringkasan (soft)
│ Keluhan singkat…         │
│ [   Konfirmasi janji   ] │
└──────────────────────────┘
```

Wireframe dashboard resepsionis (desktop):

```
┌────────┬──────────────────────────────────────┐
│ Menu   │ Dashboard                  [Buat janji]│
│        │ [18 hari ini][7 selesai][2 batal][1 …]│
│        │ ┌ Jadwal hari ini ───────────────────┐│
│        │ │ 09:00 Budi S.   dr. Alya   Selesai ││
│        │ │ 10:00 Rizky P.  dr. Alya   Dipesan ││
│        │ └────────────────────────────────────┘│
└────────┴──────────────────────────────────────┘
```

## 6. Pola interaksi dan state

Setiap halaman yang memuat data **wajib** punya tiga state:
- **Loading:** `Skeleton` berbentuk konten sebenarnya, bukan spinner penuh layar.
- **Kosong:** `EmptyState` dengan ajakan bertindak, mis. “Belum ada janji. Buat janji pertama Anda.”
- **Error:** `ErrorState` memuat pesan dari `messageForCode()` dan tombol “Coba lagi”.

**Alur konflik booking (409 `SLOT_TAKEN`)**, inti demo 30%:
1. Pasien menekan “Konfirmasi janji”; tombol *loading* dan dinonaktifkan.
2. Respons 409 → toast `warning`: “Slot 10:00 baru saja diambil pasien lain. Silakan pilih jam lain.”
3. Daftar slot dimuat ulang otomatis; slot itu kini “terisi”; pilihan sebelumnya dikosongkan; fokus pindah ke slot tersedia pertama.
4. Pasien tidak perlu mengulang dari awal (dokter dan tanggal tetap).

Pola lain:
- **Double-click/retry** (idempotent, respons 200): diperlakukan sukses, tanpa pesan error.
- **`PATIENT_OVERLAP`:** pesan “Anda sudah punya janji pada jam yang sama” + tautan ke janji tersebut.
- **Pembatalan:** selalu lewat `ConfirmDialog`; jika melewati batas 2 jam, tombol dinonaktifkan dengan penjelasan alasannya.
- **Sesi berakhir (401):** diarahkan ke login dengan toast “Sesi berakhir. Silakan login kembali.”
- **Offline/server mati (`NETWORK_ERROR`):** spanduk di atas konten, bukan toast yang cepat hilang.

## 7. Copywriting

- Bahasa Indonesia, sentence case, kalimat aktif, nada ramah tetapi lugas, tanpa permintaan maaf berlebihan.
- Tombol menyebut aksinya. Nama aksi dipakai konsisten sepanjang alur, dan toast sukses meneruskan kata kerja yang sama:

| Tombol | Toast sukses |
|---|---|
| Konfirmasi janji | Janji dikonfirmasi |
| Batalkan janji | Janji dibatalkan |
| Tandai selesai | Ditandai selesai |
| Simpan rekam medis | Rekam medis disimpan |
| Simpan perubahan | Perubahan disimpan |

- Istilah baku: pasien menyebut **“Janji”**, resepsionis menyebut **“Janji temu”**. Zona waktu selalu ditulis **WITA**.
- Format tanggal: “Selasa, 1 Desember 2026”; ringkas: “1 Des 2026”. Jam 24 jam: “10:00”.
- Pesan error mengikuti `src/api/errors.ts` (satu sumber). Jangan menulis pesan baru di komponen.

## 8. Kepadatan (resepsionis)

Tema ini sengaja lembut; untuk layar kerja resepsionis dipakai mode `data-density="compact"` pada `ReceptionistShell`:
- padding kartu 12px (bukan 16px), tinggi baris tabel 44px, ukuran teks tabel 14px;
- radius kontrol 12px, border memakai `line-strong` agar baris dan kolom tetap tegas;
- header tabel lengket berlatar `soft`;
- tombol aksi memakai ukuran `sm`.

Pasien tetap pada kepadatan default (longgar).

## 9. Responsif

Mobile-first dengan breakpoint Tailwind bawaan (`sm` 640, `md` 768, `lg` 1024, `xl` 1280). Target sentuh minimal **44×44px**. Tabel di bawah `md` menjadi daftar kartu. Tidak ada scroll horizontal pada body; konten lebar (tabel) menggulir di dalam wadahnya.

## 10. Aksesibilitas

- Kontras teks minimal AA (4.5:1); status tidak hanya dibedakan lewat warna.
- Semua elemen interaktif bisa dijangkau keyboard dengan fokus terlihat (§2.3).
- `SlotPicker` dan `DayStrip` mendukung navigasi panah; slot terisi diberi `aria-disabled` dan label “sudah terisi”.
- Toast memakai `aria-live`; error form dikaitkan dengan `aria-describedby`.
- Hormati `prefers-reduced-motion`: tanpa transisi selain perubahan opasitas.

## 11. Gerak

Seperlunya dan menjawab aksi pengguna: tekan tombol (120ms), pilih slot (120ms), dialog dan toast muncul (fade 150ms). **Tanpa** animasi masuk pada tiap seksi, tanpa efek hover berlebih, tanpa parallax. Dinonaktifkan saat `prefers-reduced-motion`.

## 12. Aturan untuk AI

- Hanya pakai token di §2 dan komponen di §3. **Dilarang** menambah pustaka UI baru, hex/px liar, atau bayangan selain `shadow-card`.
- Tidak ada gradient, ikon emoji, atau ilustrasi dekoratif. Ikon hanya Lucide.
- Setiap komponen baru wajib menangani state yang tercantum (hover, fokus, disabled, loading, error).
- Setiap halaman data wajib punya loading, kosong, dan error (§6).
- Teks UI dalam Bahasa Indonesia sesuai §7; kode, identifier, dan kode error tetap berbahasa Inggris.
- Dependensi desain yang diizinkan (sudah terpasang): `@fontsource-variable/nunito`, `lucide-vue-next`.
