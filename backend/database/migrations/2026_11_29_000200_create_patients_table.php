<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            // Nullable: pasien walk-in dibuat resepsionis tanpa akun (A4).
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            // BR-05: RM-000001, diturunkan dari id. Diisi model setelah insert.
            $table->string('medical_record_no', 20)->nullable()->unique();
            $table->string('full_name');
            $table->date('birth_date');
            $table->string('gender', 10);
            $table->string('phone', 20);
            $table->string('address')->nullable();
            $table->timestamps();

            $table->index('full_name');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
