# AGENTS.md

Smart Clinic System: reservasi klinik pratama (UAS Vibe Coding, Tema 1). Monorepo 3-tier: `frontend/` (Vue) → `backend/` (Laravel REST API) → MySQL. Backend satu aplikasi (layered monolith), **bukan microservices**.

## Baca dulu, sebelum menulis kode

1. `REQUIREMENTS.md` (apa) → `ARCHITECTURE.md` (bagaimana) → `RULES.md` (aturan keras, MUST/MUST NOT)
2. `TASKS.md`: kerjakan **satu task** (`T-xxx`) per giliran, berurutan
3. `DESIGN.md` sebelum menyentuh UI; `docs/PRD.md` dan `docs/ASSIGNMENT.md` untuk konteks produk dan ketentuan tugas

Jika spesifikasi ambigu atau saling bertentangan: **berhenti dan tanya**, jangan mengarang.

## Stack (versi sudah diverifikasi 28 Nov 2026)

- Backend: Laravel 13, **PHP ≥ 8.4.1**, MySQL 8 (InnoDB), Sanctum, Pest 4, Pint. API-only, tanpa Blade.
- Frontend: Vue 3.5 (`<script setup lang="ts">`), Vite 8, TypeScript 6, Pinia, Vue Router 5, Tailwind 4, Vitest 5. Node ≥ 22.22.2.
- Lingkungan: Laragon (Apache + MySQL). Tes konkurensi **wajib lewat Apache**, bukan `artisan serve`.

## Perintah

```bash
# backend/
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate
composer test          # Pest (DB tes: MySQL `clinic_testing`)
composer lint          # Pint

# frontend/
npm ci                 # pakai ci (lockfile disertakan)
npm run dev            # http://localhost:5173
npm run test:unit -- --run
npm run type-check && npm run lint && npm run build
```

## Aturan yang paling sering dilanggar

- Integritas slot dijaga oleh **unique index database**. **Dilarang** check-then-insert (`exists()` lalu `create()`), mutex/cache lock sebagai pengganti constraint, dan membaca-ubah-simpan untuk perubahan status (pakai `UPDATE … WHERE status=…` lalu cek affected rows).
- Tangkap `QueryException` (1062) **di luar** `DB::transaction()`; transaksi booking sekecil mungkin.
- `patient_id` untuk role pasien selalu diturunkan dari token, bukan dari body.
- Logika bisnis di `app/Services`, bukan di controller atau komponen Vue.
- UI hanya memakai token dan komponen di `DESIGN.md`; tanpa hex/px liar, tanpa pustaka UI baru.
- Format error API seragam; kode error dan pesan mengikuti `ARCHITECTURE.md` §6.
- Jangan menambah dependency, mengubah kontrak API, atau mengubah aturan bisnis tanpa memperbarui dokumen terkait.

## Selesai berarti

Task di `TASKS.md` dicentang hanya jika DoD terpenuhi: tes hijau, linter bersih, dan (untuk perilaku baru) ada tes. Commit memakai Conventional Commits dan menyebut ID task. Gunakan identitas git lokal repo (`git config user.name` / `user.email`), jangan override identitas lewat `-c user.name=...`.
