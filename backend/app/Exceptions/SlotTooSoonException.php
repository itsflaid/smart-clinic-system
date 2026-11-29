<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Melanggar BR-03: kurang dari min_lead_minutes dari sekarang.
 */
class SlotTooSoonException extends DomainException
{
    public function __construct(string $message = 'Slot terlalu cepat. Booking minimal 60 menit sebelum jadwal.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'SLOT_TOO_SOON';
    }
}
