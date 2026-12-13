<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Support\DbErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis autentikasi. Controller hanya memanggil service ini.
 */
class AuthService
{
    /**
     * Registrasi pasien: user + profil pasien dalam satu transaksi (FR-01).
     * Nomor RM diisi hook model Patient setelah id terbentuk.
     *
     * @param  array{name: string, email: string, password: string, birth_date: string, gender: string, phone: string, address?: string|null}  $data
     */
    public function register(array $data): User
    {
        try {
            return DB::transaction(function () use ($data): User {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => UserRole::Patient,
                ]);

                $user->patient()->create([
                    'full_name' => $data['name'],
                    'birth_date' => $data['birth_date'],
                    'gender' => $data['gender'],
                    'phone' => $data['phone'],
                    'address' => $data['address'] ?? null,
                ]);

                return $user->load('patient');
            });
        } catch (QueryException $e) {
            if (! DbErrors::violates($e, 'users_email_unique')) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }
    }

    /**
     * Kredensial salah sengaja 422 VALIDATION_ERROR, bukan 401, agar klien
     * tidak mengira sesi kedaluwarsa (ARCHITECTURE.md §6).
     */
    public function attempt(string $email, string $password): User
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return $user->load('patient');
    }

    public function issueToken(User $user): string
    {
        return $user->createToken('api')->plainTextToken;
    }
}
