<?php

declare(strict_types=1);

use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('membatasi booking hingga 30 permintaan per menit per user', function () {
    $patient = Patient::factory()->create();
    Sanctum::actingAs($patient->user);

    // Payload kosong sengaja dipakai agar tidak membuat appointment dan
    // kuota terpakai oleh request yang benar-benar sampai ke controller.
    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->postJson('/api/v1/appointments', [])->assertUnprocessable();
    }

    $this->postJson('/api/v1/appointments', [])
        ->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS')
        ->assertJsonPath('message', 'Terlalu banyak permintaan. Coba lagi sebentar.')
        ->assertHeader('Retry-After');
});

it('tidak membagi kuota booking antaruser', function () {
    $first = Patient::factory()->create();
    $second = Patient::factory()->create();

    Sanctum::actingAs($first->user);
    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->postJson('/api/v1/appointments', [])->assertUnprocessable();
    }

    Sanctum::actingAs($second->user);
    $this->postJson('/api/v1/appointments', [])->assertUnprocessable();
});
