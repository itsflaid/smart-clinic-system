<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Basis semua error bisnis yang boleh sampai ke klien.
 *
 * Service melempar turunan kelas ini; ApiExceptionRenderer yang mengubahnya
 * menjadi JSON seragam. Daftar kode: ARCHITECTURE.md §6.
 */
abstract class DomainException extends RuntimeException
{
    /** Status HTTP yang dikembalikan ke klien. */
    abstract public function httpStatus(): int;

    /** Kode error stabil yang dibaca klien (bukan pesan). */
    abstract public function errorCode(): string;
}
