<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Slot di luar grid/jadwal atau dokter nonaktif (AC-06).
 */
class SlotInvalidException extends DomainException
{
    public function __construct(string $message = 'Slot tidak valid. Silakan pilih slot yang tersedia.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'SLOT_INVALID';
    }
}
