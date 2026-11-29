<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;

it('memakai nilai role yang sesuai kontrak API', function () {
    expect(UserRole::Patient->value)->toBe('patient')
        ->and(UserRole::Receptionist->value)->toBe('receptionist');
});

it('menandai semua status selain BOOKED sebagai status akhir', function () {
    expect(AppointmentStatus::Booked->isFinal())->toBeFalse()
        ->and(AppointmentStatus::Completed->isFinal())->toBeTrue()
        ->and(AppointmentStatus::Cancelled->isFinal())->toBeTrue()
        ->and(AppointmentStatus::NoShow->isFinal())->toBeTrue();
});
