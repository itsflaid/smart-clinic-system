<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * FR-43: transisi dari status yang sudah berubah ditolak (AC-05).
 * Dipicu oleh UPDATE bersyarat yang affected rows = 0.
 */
class InvalidStateTransitionException extends DomainException
{
    public function __construct(string $message = 'Status appointment sudah berubah. Silakan muat ulang data.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'INVALID_STATE_TRANSITION';
    }
}
