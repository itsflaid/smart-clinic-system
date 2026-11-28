<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use Illuminate\Support\Facades\Route;

it('menjawab ping dengan 200', function () {
    $this->getJson('/api/v1/ping')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok');
});

it('mengembalikan 404 JSON seragam untuk route tak dikenal', function () {
    $this->getJson('/api/v1/tidak-ada')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND')
        ->assertJsonStructure(['message', 'code']);
});

it('mengembalikan 401 UNAUTHENTICATED tanpa token', function () {
    Route::middleware('auth:sanctum')->get('api/v1/__test/protected', fn () => 'ok');

    $this->getJson('/api/v1/__test/protected')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('mengembalikan 422 VALIDATION_ERROR beserta errors per field', function () {
    Route::post('api/v1/__test/validate', fn () => request()->validate(['email' => 'required|email']));

    $this->postJson('/api/v1/__test/validate', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['message', 'code', 'errors' => ['email']]);
});

it('merender DomainException menjadi status dan kode yang ditentukannya', function () {
    Route::get('api/v1/__test/domain', function () {
        throw new class('Slot sudah diambil.') extends DomainException
        {
            public function httpStatus(): int
            {
                return 409;
            }

            public function errorCode(): string
            {
                return 'SLOT_TAKEN';
            }
        };
    });

    $this->getJson('/api/v1/__test/domain')
        ->assertStatus(409)
        ->assertExactJson(['message' => 'Slot sudah diambil.', 'code' => 'SLOT_TAKEN']);
});

it('menyembunyikan detail error tak terduga (AC-09)', function () {
    Route::get('api/v1/__test/boom', fn () => throw new RuntimeException('SQLSTATE[23000] rahasia internal'));

    $response = $this->getJson('/api/v1/__test/boom')
        ->assertStatus(500)
        ->assertJsonPath('code', 'SERVER_ERROR');

    expect($response->getContent())->not->toContain('SQLSTATE')->not->toContain('rahasia');
});
