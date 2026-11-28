<?php

declare(strict_types=1);

it('memiliki konfigurasi klinik sesuai REQUIREMENTS', function () {
    expect(config('clinic.timezone'))->toBe('Asia/Makassar')
        ->and(config('clinic.slot_minutes'))->toBe(30)
        ->and(config('clinic.min_lead_minutes'))->toBe(60)
        ->and(config('clinic.booking_horizon_days'))->toBe(30)
        ->and(config('clinic.cancel_cutoff_hours'))->toBe(2);
});

it('menjaga slot membagi satu jam secara rata (grid :00/:30)', function () {
    expect(60 % config('clinic.slot_minutes'))->toBe(0);
});
