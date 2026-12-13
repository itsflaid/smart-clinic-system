<?php

declare(strict_types=1);

use App\Models\Patient;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registerPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Budi Pasien',
        'email' => 'budi@example.test',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'birth_date' => '1995-04-12',
        'gender' => 'L',
        'phone' => '081234567890',
        'address' => 'Jl. Merdeka No. 1',
    ], $overrides);
}

function bearerToken(User $user): string
{
    return $user->createToken('api')->plainTextToken;
}

it('mendaftarkan pasien baru beserta nomor RM', function () {
    $response = $this->postJson('/api/v1/auth/register', registerPayload());

    $response->assertCreated()
        ->assertJsonPath('data.user.email', 'budi@example.test')
        ->assertJsonPath('data.user.role', 'patient')
        ->assertJsonPath('data.user.patient.full_name', 'Budi Pasien')
        ->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'name', 'email', 'role', 'patient' => ['medical_record_no', 'phone']],
            ],
        ]);

    expect($response->json('data.user.patient.medical_record_no'))->toMatch('/^RM-\d{6}$/')
        ->and($response->getContent())->not->toContain('password');

    $this->assertDatabaseHas('users', ['email' => 'budi@example.test', 'role' => 'patient']);
    $this->assertDatabaseHas('patients', ['full_name' => 'Budi Pasien', 'user_id' => User::first()->id]);
});

it('menolak registrasi dengan email yang sudah dipakai', function () {
    User::factory()->create(['email' => 'budi@example.test']);

    $this->postJson('/api/v1/auth/register', registerPayload())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonPath('errors.email.0', 'email sudah digunakan.');
});

it('menjawab email ganda dari database sebagai error validasi', function () {
    $data = [
        'name' => 'Ganda', 'email' => 'ganda@clinic.test', 'password' => 'password123',
        'birth_date' => '2000-01-01', 'gender' => 'L', 'phone' => '0811',
    ];

    app(AuthService::class)->register($data);

    expect(fn () => app(AuthService::class)->register($data))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('users', 1);
});

it('menolak registrasi dengan data tidak lengkap', function () {
    $this->postJson('/api/v1/auth/register', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['errors' => ['name', 'email', 'password', 'birth_date', 'gender', 'phone']]);
});

it('login mengembalikan token dan profil pengguna', function () {
    $patient = Patient::factory()->create();
    $patient->user->update(['password' => 'rahasia123']);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $patient->user->email,
        'password' => 'rahasia123',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.user.id', $patient->user->id)
        ->assertJsonPath('data.user.role', 'patient')
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email', 'role']]]);

    expect($response->getContent())->not->toContain('password');
});

it('kredensial salah menghasilkan 422, bukan 401', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'salah-sekali',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonPath('errors.email.0', 'Email atau kata sandi yang Anda masukkan salah.');
});

it('me mengembalikan user yang sedang login beserta profil pasien', function () {
    $patient = Patient::factory()->create();

    $this->withToken(bearerToken($patient->user))
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $patient->user_id)
        ->assertJsonPath('data.patient.id', $patient->id)
        ->assertJsonMissingPath('data.password');
});

it('logout mencabut token yang sedang dipakai', function () {
    $user = User::factory()->create();
    $token = bearerToken($user);

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    // Guard menyimpan user antar-request di dalam satu tes; reset agar
    // request berikutnya benar-benar memakai token yang sudah dicabut.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('menolak akses tanpa token (AC-08)', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});
