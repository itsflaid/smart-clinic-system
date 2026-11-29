<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PingController;
use Illuminate\Support\Facades\Route;

/*
| Prefix "api" otomatis dari bootstrap/app.php, jadi path akhir: /api/v1/...
| Kontrak endpoint lengkap: ARCHITECTURE.md §6. Tambahkan route sesuai TASKS.md.
*/
Route::prefix('v1')->group(function (): void {
    Route::get('ping', PingController::class)->name('api.v1.ping');

    Route::prefix('auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->name('api.v1.auth.register');
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('api.v1.auth.login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        });
    });
});
