<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Melanggar BR-03: melewati booking_horizon_days.
 */
class SlotTooFarException extends DomainException
{
    public function __construct(string $message = 'Slot terlalu jauh. Booking maksimal 30 hari ke depan.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'SLOT_TOO_FAR';
    }
}
