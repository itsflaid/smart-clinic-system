<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    Route::middleware(['auth:sanctum', 'role:receptionist'])
        ->get('/api/v1/__test/receptionist-only', fn () => response()->json(['data' => ['ok' => true]]));
});

it('menolak pasien pada route khusus resepsionis', function () {
    Sanctum::actingAs(User::factory()->patient()->create());

    $this->getJson('/api/v1/__test/receptionist-only')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('mengizinkan resepsionis pada route khusus resepsionis', function () {
    Sanctum::actingAs(User::factory()->receptionist()->create());

    $this->getJson('/api/v1/__test/receptionist-only')
        ->assertOk()
        ->assertJsonPath('data.ok', true);
});

it('menolak permintaan tanpa token sebelum memeriksa role (AC-08)', function () {
    $this->getJson('/api/v1/__test/receptionist-only')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('membatasi login lima percobaan per menit', function () {
    $payload = ['email' => 'tidak-ada@example.test', 'password' => 'salah'];

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', $payload)->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', $payload)
        ->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});

it('tidak memblokir akun lain pada IP yang sama saat batas per akun tercapai', function () {
    $emailA = 'a@example.test';
    $emailB = 'b@example.test';

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => $emailA, 'password' => 'salah'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => $emailB, 'password' => 'salah'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});

it('membatasi percobaan login per IP saat email dirotasi', function () {
    foreach (range(1, 30) as $attempt) {
        $this->postJson('/api/v1/auth/login', [
            'email' => "user{$attempt}@example.test",
            'password' => 'salah',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'user31@example.test', 'password' => 'salah'])
        ->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});
