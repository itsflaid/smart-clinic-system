<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Slot sudah lewat (AC-06).
 */
class SlotInPastException extends DomainException
{
    public function __construct(string $message = 'Slot sudah lewat. Silakan pilih slot lain.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'SLOT_IN_PAST';
    }
}
