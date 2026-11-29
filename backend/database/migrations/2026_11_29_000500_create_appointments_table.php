<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('booked_by')->constrained('users')->restrictOnDelete();
            // Disimpan UTC, detik selalu 00 (RULES.md §2).
            $table->dateTime('slot_start');
            $table->dateTime('slot_end');
            $table->string('status', 20);
            $table->string('reason')->nullable();

            // Inti 30%: NULL saat CANCELLED sehingga baris batal tidak memblokir
            // slot yang sama (NULL != NULL di unique index MySQL).
            $table->tinyInteger('is_active')->nullable()
                ->storedAs("IF(status = 'CANCELLED', NULL, 1)");

            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            // BR-01: satu dokter + satu slot hanya satu appointment aktif.
            $table->unique(
                ['doctor_id', 'slot_start', 'is_active'],
                'appointments_doctor_slot_active_unique',
            );
            // BR-02: satu pasien + satu slot hanya satu appointment aktif (lintas dokter).
            $table->unique(
                ['patient_id', 'slot_start', 'is_active'],
                'appointments_patient_slot_active_unique',
            );

            $table->index(['status', 'slot_start'], 'appointments_status_slot_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
