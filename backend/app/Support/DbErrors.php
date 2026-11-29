<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Menerjemahkan error database ke keputusan domain. Nama index dipakai
 * sebagai sumber kebenaran, bukan teks pesan yang bisa berubah.
 */
final class DbErrors
{
    public static function isDuplicateKey(QueryException $e): bool
    {
        // QueryException::getCode() mengembalikan SQLSTATE ('23000'),
        // kode driver 1062 ada di errorInfo[1].
        return ($e->errorInfo[1] ?? null) === 1062
            || str_contains($e->getMessage(), 'Duplicate entry');
    }

    public static function violates(QueryException $e, string $indexName): bool
    {
        return self::isDuplicateKey($e) && str_contains($e->getMessage(), $indexName);
    }
}
