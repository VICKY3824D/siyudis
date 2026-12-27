<?php

use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->roleMahasiswa = Role::create(['name' => 'mahasiswa', 'is_system' => true]);
    $this->roleAdmin = Role::create(['name' => 'super_admin', 'is_system' => true]);

    $this->prodi1 = ProgramStudi::create(['nama_prodi' => 'Teknik Informatika']);
    $this->prodi2 = ProgramStudi::create(['nama_prodi' => 'Teknologi Rekayasa Perangkat Lunak']);

    $this->user = User::create([
        'nomor_induk' => '21/123456/TK/00001',
        'nama' => 'Budi Santoso',
        'email' => 'budi@mail.ugm.ac.id',
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi1->id,
    ]);

    $this->otherUser = User::create([
        'nomor_induk' => '21/999999/TK/99999',
        'nama' => 'Other User',
        'email' => 'other@mail.ugm.ac.id',
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi1->id,
    ]);
});

test('unauthenticated user cannot view or update profile', function () {
    $this->getJson('/api/profile')->assertUnauthorized();
    $this->putJson('/api/profile', ['nama' => 'Test'])->assertUnauthorized();
    $this->patchJson('/api/me', ['nama' => 'Test'])->assertUnauthorized();
});

test('authenticated user can view profile via /api/profile and /api/me', function () {
    Sanctum::actingAs($this->user);

    $responseProfile = $this->getJson('/api/profile');
    $responseProfile->assertOk()
        ->assertJson([
            'status' => 'success',
            'data' => [
                'id' => $this->user->id,
                'nama' => 'Budi Santoso',
                'email' => 'budi@mail.ugm.ac.id',
                'nomor_induk' => '21/123456/TK/00001',
                'program_studi' => [
                    'id' => $this->prodi1->id,
                    'nama_prodi' => 'Teknik Informatika',
                ],
                'role' => [
                    'id' => $this->roleMahasiswa->id,
                    'name' => 'mahasiswa',
                ],
            ],
        ]);

    $responseMe = $this->getJson('/api/me');
    $responseMe->assertOk()
        ->assertJson([
            'status' => 'success',
            'data' => [
                'id' => $this->user->id,
            ],
        ]);
});

test('user can update nomor_induk and program_studi_id together with nama via PUT /api/profile', function () {
    Sanctum::actingAs($this->user);

    $payload = [
        'nama' => 'Budi Santoso Updated',
        'nomor_induk' => '21/654321/TK/00002',
        'program_studi_id' => $this->prodi2->id,
    ];

    $response = $this->putJson('/api/profile', $payload);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Profil berhasil diperbarui',
            'data' => [
                'nama' => 'Budi Santoso Updated',
                'nomor_induk' => '21/654321/TK/00002',
                'program_studi_id' => $this->prodi2->id,
            ],
        ]);

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'nama' => 'Budi Santoso Updated',
        'nomor_induk' => '21/654321/TK/00002',
        'program_studi_id' => $this->prodi2->id,
    ]);
});

test('user can update profile via PATCH /api/me', function () {
    Sanctum::actingAs($this->user);

    $response = $this->patchJson('/api/me', [
        'nomor_induk' => '21/777777/TK/00007',
    ]);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Profil berhasil diperbarui',
            'data' => [
                'nomor_induk' => '21/777777/TK/00007',
            ],
        ]);

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'nomor_induk' => '21/777777/TK/00007',
    ]);
});

test('user cannot use already taken nomor_induk', function () {
    Sanctum::actingAs($this->user);

    $response = $this->putJson('/api/profile', [
        'nomor_induk' => $this->otherUser->nomor_induk,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['nomor_induk']);
});

test('user can keep own nomor_induk when updating other fields', function () {
    Sanctum::actingAs($this->user);

    $response = $this->putJson('/api/profile', [
        'program_studi_id' => $this->prodi2->id,
        'nomor_induk' => $this->user->nomor_induk,
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'program_studi_id' => $this->prodi2->id,
        'nomor_induk' => $this->user->nomor_induk,
    ]);
});

test('user cannot assign non-existent program_studi_id', function () {
    Sanctum::actingAs($this->user);

    $response = $this->putJson('/api/profile', [
        'program_studi_id' => 99999,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['program_studi_id']);
});

test('avatar cannot be set to an arbitrary URL string', function () {
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', [
        'avatar' => 'https://tracker.example.com/pixel.gif',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['avatar']);

    expect($this->user->fresh()->avatar)->not->toBe('https://tracker.example.com/pixel.gif');
});

test('avatar can be removed by sending null', function () {
    $this->user->update(['avatar' => 'https://lh3.googleusercontent.com/a/google-avatar']);
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', ['avatar' => null])->assertOk();

    expect($this->user->fresh()->avatar)->toBeNull();
});

test('user can upload avatar image file', function () {
    Storage::fake('public');
    Sanctum::actingAs($this->user);

    $file = UploadedFile::fake()->image('profile.jpg', 200, 200);

    $response = $this->postJson('/api/profile', [
        '_method' => 'PUT',
        'avatar' => $file,
    ]);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Profil berhasil diperbarui',
        ]);

    $this->user->refresh();
    expect($this->user->avatar)->toContain('/storage/avatars/');
    Storage::disk('public')->assertExists(str_replace(asset('storage/'), '', $this->user->avatar));
});

test('kaprodi cannot change own program_studi_id via profile update endpoint', function () {
    $kaprodi = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'kaprodi'])->id,
        'program_studi_id' => $this->prodi1->id,
    ]);
    Sanctum::actingAs($kaprodi);

    $response = $this->putJson('/api/profile', [
        'nama' => 'Kaprodi Baru',
        'program_studi_id' => $this->prodi2->id,
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('users', [
        'id' => $kaprodi->id,
        'program_studi_id' => $this->prodi1->id,
    ]);
});

test('nama bisa diubah lewat profil tapi email dari SSO tetap read-only (N-04)', function () {
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', [
        'nama' => 'Budi Santoso Putra',
        'email' => 'palsu@mail.ugm.ac.id',
    ])->assertOk()
        ->assertJsonPath('data.nama', 'Budi Santoso Putra');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'nama' => 'Budi Santoso Putra',
        'email' => 'budi@mail.ugm.ac.id',
    ]);
});

test('nama bisa dikirim dengan key name seperti halaman profil approver', function () {
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', ['name' => 'Budi S.'])->assertOk();

    expect($this->user->fresh()->nama)->toBe('Budi S.');
});

test('nama tidak boleh dikosongkan lewat profil', function () {
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', ['nama' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nama']);
});

test('prodi mahasiswa terkunci setelah punya pengajuan', function () {
    PengajuanYudisium::factory()->create([
        'user_id' => $this->user->id,
        'yudisium_event_id' => YudisiumEvent::factory()->create()->id,
        'status' => 'submitted',
    ]);
    Sanctum::actingAs($this->user);

    $this->putJson('/api/profile', ['program_studi_id' => $this->prodi2->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['program_studi_id']);

    $this->putJson('/api/profile', ['program_studi_id' => $this->prodi1->id])
        ->assertOk();

    expect($this->user->fresh()->program_studi_id)->toBe($this->prodi1->id);
});

test('role_id cannot be modified via profile update endpoint', function () {
    Sanctum::actingAs($this->user);

    $response = $this->putJson('/api/profile', [
        'nama' => 'Hacker Trying Role Escalation',
        'role_id' => $this->roleAdmin->id,
    ]);

    $response->assertOk();
    $this->user->refresh();
    expect($this->user->role_id)->toBe($this->roleMahasiswa->id);
});

test('pejabat melengkapi NIP di profilnya dan perubahannya tercatat di riwayat', function () {
    $kadep = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'kadep'])->id,
        'nomor_induk' => 'STAFF-abc12345',
    ]);
    Sanctum::actingAs($kadep);

    $this->putJson('/api/profile', ['name' => $kadep->nama, 'nomor_induk' => '19821222 201610 1 001'])
        ->assertOk()
        ->assertJsonPath('data.nomor_induk', '198212222016101001');

    $riwayat = RiwayatPerubahan::where('target_user_id', $kadep->id)->sole();

    expect($riwayat->ringkasan)->toBe("NIP {$kadep->nama} diubah")
        ->and($riwayat->detail()->sole()->nilai_baru)->toBe('198212222016101001');
});

test('NIP pejabat yang bukan 18 angka ditolak 422 di profil', function () {
    $kadep = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kadep'])->id]);
    $nipLama = $kadep->nomor_induk;
    Sanctum::actingAs($kadep);

    $this->putJson('/api/profile', ['name' => $kadep->nama, 'nomor_induk' => '19821222'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nomor_induk' => 'NIP harus terdiri dari 18 angka.']);

    expect($kadep->fresh()->nomor_induk)->toBe($nipLama);
});
