<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * BR-02 dilanggar: pasien sudah punya appointment aktif di jam yang sama (AC-02).
 */
class PatientOverlapException extends DomainException
{
    public function __construct(string $message = 'Anda sudah memiliki appointment pada jam yang sama.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'PATIENT_OVERLAP';
    }
}
