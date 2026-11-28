<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Konfigurasi Klinik
|--------------------------------------------------------------------------
| Sumber kebenaran aturan bisnis yang berupa angka. Lihat REQUIREMENTS.md
| (BR-03, BR-04) dan ARCHITECTURE.md §11. Jangan hardcode nilai ini di kode.
*/

return [
    // Zona waktu klinik untuk menghitung grid slot (database & API tetap UTC).
    'timezone' => 'Asia/Makassar',

    // Durasi slot tetap, grid menit :00 dan :30 (asumsi A1).
    'slot_minutes' => 30,

    // BR-03: booking minimal N menit dari sekarang dan maksimal N hari ke depan.
    'min_lead_minutes' => 60,
    'booking_horizon_days' => 30,

    // BR-04: pembatalan oleh pasien paling lambat N jam sebelum slot.
    'cancel_cutoff_hours' => 2,
];
