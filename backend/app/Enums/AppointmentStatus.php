<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Siklus hidup appointment (FR-40). Nilai disimpan apa adanya di kolom
 * `status` dan dipakai ekspresi generated `is_active` (ARCHITECTURE.md §4).
 */
enum AppointmentStatus: string
{
    case Booked = 'BOOKED';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
    case NoShow = 'NO_SHOW';

    /** Status akhir tidak boleh berubah lagi (FR-40). */
    public function isFinal(): bool
    {
        return $this !== self::Booked;
    }
}
