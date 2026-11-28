<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\PingController;
use Illuminate\Support\Facades\Route;

/*
| Prefix "api" otomatis dari bootstrap/app.php, jadi path akhir: /api/v1/...
| Kontrak endpoint lengkap: ARCHITECTURE.md §6. Tambahkan route sesuai TASKS.md.
*/
Route::prefix('v1')->group(function (): void {
    Route::get('ping', PingController::class)->name('api.v1.ping');
});
