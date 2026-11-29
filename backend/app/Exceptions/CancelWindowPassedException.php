<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * BR-04 / FR-41: pasien membatalkan kurang dari 2 jam sebelum slot.
 */
class CancelWindowPassedException extends DomainException
{
    public function __construct(string $message = 'Batas pembatalan sudah lewat (minimal 2 jam sebelum jadwal).')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'CANCEL_WINDOW_PASSED';
    }
}
