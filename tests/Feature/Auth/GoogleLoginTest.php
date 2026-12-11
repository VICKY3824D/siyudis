<?php

use App\Models\Role;
use App\Models\User;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->roleStaf = Role::factory()->create(['name' => 'staf_akademik']);
});

function loginGoogleSebagai(string $id, string $email, string $nama = 'Pengguna UGM'): void
{
    Socialite::fake('google', GoogleUser::fake([
        'id' => $id,
        'name' => $nama,
        'email' => $email,
        'avatar' => 'https://lh3.googleusercontent.com/foto.png',
    ]));
}

test('user baru otomatis menjadi mahasiswa dan menerima token', function () {
    loginGoogleSebagai('google-1', 'ani@mail.ugm.ac.id', 'Ani');

    $this->getJson('/api/auth/google/callback')
        ->assertOk()
        ->assertJsonPath('data.user.email', 'ani@mail.ugm.ac.id')
        ->assertJsonStructure(['data' => ['token']]);

    expect(User::where('email', 'ani@mail.ugm.ac.id')->sole())
        ->role_id->toBe($this->roleMahasiswa->id)
        ->google_id->toBe('google-1');
});

test('akun nonaktif ditolak 403 tanpa token', function () {
    $user = User::factory()->create([
        'role_id' => $this->roleStaf->id,
        'email' => 'staf@ugm.ac.id',
        'google_id' => 'google-2',
        'is_active' => false,
    ]);

    loginGoogleSebagai('google-2', 'staf@ugm.ac.id');

    $this->getJson('/api/auth/google/callback')
        ->assertForbidden()
        ->assertJsonMissingPath('data.token');

    expect($user->tokens()->count())->toBe(0);
});

test('akun yang didaftarkan admin terhubung lewat email saat login pertama', function () {
    $user = User::factory()->create([
        'role_id' => $this->roleStaf->id,
        'email' => 'staf@ugm.ac.id',
        'google_id' => null,
    ]);

    loginGoogleSebagai('google-3', 'staf@ugm.ac.id');

    $this->getJson('/api/auth/google/callback')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);

    expect($user->fresh()->google_id)->toBe('google-3');
});

test('email yang sudah terhubung ke google_id lain tidak bisa diambil alih (N-04)', function () {
    $user = User::factory()->create([
        'role_id' => $this->roleStaf->id,
        'email' => 'staf@ugm.ac.id',
        'google_id' => 'google-asli',
    ]);

    loginGoogleSebagai('google-lain', 'staf@ugm.ac.id');

    $this->getJson('/api/auth/google/callback')->assertStatus(409);

    expect($user->fresh()->google_id)->toBe('google-asli')
        ->and($user->tokens()->count())->toBe(0);
});

test('foto profil yang sudah diunggah tidak ditimpa foto google saat login', function () {
    $user = User::factory()->create([
        'role_id' => $this->roleMahasiswa->id,
        'email' => 'ani@mail.ugm.ac.id',
        'google_id' => 'google-1',
        'avatar' => 'http://localhost/storage/avatars/foto-sendiri.png',
    ]);

    loginGoogleSebagai('google-1', 'ani@mail.ugm.ac.id');

    $this->getJson('/api/auth/google/callback')->assertOk();

    expect($user->fresh()->avatar)->toBe('http://localhost/storage/avatars/foto-sendiri.png');
});

test('kegagalan autentikasi google tidak membocorkan pesan error internal', function () {
    Laravel\Socialite\Facades\Socialite::shouldReceive('driver->stateless->user')
        ->andThrow(new RuntimeException('detail internal rahasia'));

    $this->getJson('/api/auth/google/callback')
        ->assertServerError()
        ->assertJsonPath('message', 'Autentikasi Google gagal. Silakan coba login ulang.');
});
