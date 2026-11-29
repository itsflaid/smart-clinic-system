<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Membatasi route berdasarkan role (RULES.md §4). Contoh: role:receptionist.
 * Otorisasi level objek tetap di Policy.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $allowed = array_map(
            static fn (string $role): UserRole => UserRole::from($role),
            $roles,
        );

        if ($user === null || ! in_array($user->role, $allowed, true)) {
            throw new AccessDeniedHttpException;
        }

        return $next($request);
    }
}
