<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * BR-01 dilanggar: dokter sudah punya appointment aktif di slot itu (AC-01).
 */
class SlotTakenException extends DomainException
{
    public function __construct(string $message = 'Slot sudah diambil. Silakan pilih slot lain.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'SLOT_TAKEN';
    }
}
