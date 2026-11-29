<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('mengembalikan pesan validasi dalam Bahasa Indonesia', function () {
    Route::post('api/v1/__test/validate-id', fn () => request()->validate([
        'email' => 'required|email',
        'password' => 'required|min:8',
    ]));

    $response = $this->postJson('/api/v1/__test/validate-id', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonPath('errors.email.0', 'email wajib diisi.')
        ->assertJsonPath('errors.password.0', 'kata sandi wajib diisi.');

    // Tidak boleh ada kunci mentah seperti "validation.required" yang bocor.
    expect($response->getContent())->not->toContain('validation.');
});

it('memakai bahasa Indonesia untuk pesan aturan bertingkat', function () {
    Route::post('api/v1/__test/validate-min', fn () => request()->validate([
        'password' => 'required|min:8',
    ]));

    $this->postJson('/api/v1/__test/validate-min', ['password' => 'pendek'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.password.0', 'kata sandi harus terdiri dari minimal 8 karakter.');
});
