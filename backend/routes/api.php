<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DoctorController;
use App\Http\Controllers\Api\V1\MedicalRecordController;
use App\Http\Controllers\Api\V1\PatientController;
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
            ->middleware('throttle:login')
            ->name('api.v1.auth.login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        });
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('appointments', [AppointmentController::class, 'store'])
            ->middleware('throttle:booking')
            ->name('api.v1.appointments.store');
        Route::get('appointments', [AppointmentController::class, 'index'])->name('api.v1.appointments.index');
        Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->name('api.v1.appointments.show');
        Route::patch('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->name('api.v1.appointments.cancel');
        Route::get('appointments/{appointment}/medical-record', [MedicalRecordController::class, 'show'])
            ->name('api.v1.appointments.medical-record.show');
        Route::get('patients/{patient}/medical-records', [MedicalRecordController::class, 'history'])
            ->name('api.v1.patients.medical-records');

        // "me" harus didefinisikan sebelum "/patients/{patient}".
        Route::middleware('role:patient')->group(function (): void {
            Route::get('patients/me', [PatientController::class, 'me'])->name('api.v1.patients.me');
            Route::put('patients/me', [PatientController::class, 'updateMe'])->name('api.v1.patients.update-me');
        });

        Route::get('doctors', [DoctorController::class, 'index'])->name('api.v1.doctors.index');
        Route::get('doctors/{doctor}/slots', [DoctorController::class, 'slots'])->name('api.v1.doctors.slots');
        Route::get('doctors/{doctor}', [DoctorController::class, 'show'])->name('api.v1.doctors.show');

        Route::middleware('role:receptionist')->group(function (): void {
            Route::post('doctors', [DoctorController::class, 'store'])->name('api.v1.doctors.store');
            Route::put('doctors/{doctor}', [DoctorController::class, 'update'])->name('api.v1.doctors.update');
            Route::put('doctors/{doctor}/schedules', [DoctorController::class, 'updateSchedules'])
                ->name('api.v1.doctors.schedules.update');

            Route::patch('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
                ->name('api.v1.appointments.reschedule');
            Route::patch('appointments/{appointment}/complete', [AppointmentController::class, 'complete'])
                ->name('api.v1.appointments.complete');
            Route::patch('appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])
                ->name('api.v1.appointments.no-show');
            Route::put('appointments/{appointment}/medical-record', [MedicalRecordController::class, 'store'])
                ->name('api.v1.appointments.medical-record.upsert');

            Route::get('patients', [PatientController::class, 'index'])->name('api.v1.patients.index');
            Route::post('patients', [PatientController::class, 'store'])->name('api.v1.patients.store');
            Route::get('patients/{patient}', [PatientController::class, 'show'])->name('api.v1.patients.show');
            Route::put('patients/{patient}', [PatientController::class, 'update'])->name('api.v1.patients.update');
        });
    });
});
