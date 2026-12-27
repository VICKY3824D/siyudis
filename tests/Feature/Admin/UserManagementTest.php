<?php

use App\Models\BeritaAcara;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->roles = collect(['super_admin', 'staf_akademik', 'mahasiswa', 'kaprodi', 'manit', 'kadep'])
        ->mapWithKeys(fn (string $name) => [$name => Role::factory()->create(['name' => $name])]);

    $this->admin = User::factory()->create(['role_id' => $this->roles['super_admin']->id, 'nama' => 'Admin Utama']);
    $this->prodiA = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi A (TRPL)']);
    $this->prodiB = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi B (TRI)']);
});

function buatUser(string $role, array $atribut = []): User
{
    return User::factory()->create(array_merge(['role_id' => test()->roles[$role]->id], $atribut));
}

function bukaPeriode(): YudisiumEvent
{
    return YudisiumEvent::factory()->create(['is_active' => true]);
}

// --- SA-01 ---

test('daftar pengguna bisa difilter role, status aktif, dan dicari lewat NIM', function () {
    buatUser('mahasiswa', ['nama' => 'Ani', 'nomor_induk' => '24/111111/SV/00001', 'program_studi_id' => $this->prodiA->id]);
    buatUser('mahasiswa', ['nama' => 'Budi', 'nomor_induk' => '24/222222/SV/00002', 'is_active' => false]);
    buatUser('staf_akademik', ['nama' => 'Citra']);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/admin/users?role=mahasiswa&is_active=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama', 'Ani')
        ->assertJsonPath('data.0.is_active', true)
        ->assertJsonPath('data.0.program_studi.nama_prodi', 'Prodi A (TRPL)');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/admin/users?q=222222')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama', 'Budi')
        ->assertJsonPath('data.0.is_active', false);
});

test('parameter limit daftar pengguna dibatasi max_per_page', function () {
    config(['siyudis.max_per_page' => 2]);
    buatUser('staf_akademik');
    buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/admin/users?limit=100000')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2);
});

// --- SA-02: jabatan unik ---

test('kaprodi kedua untuk prodi yang sama ditolak 422', function () {
    buatUser('kaprodi', ['program_studi_id' => $this->prodiA->id]);
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", [
            'role_id' => $this->roles['kaprodi']->id,
            'program_studi_id' => $this->prodiA->id,
        ])
        ->assertStatus(422);

    expect($calon->fresh()->role_id)->toBe($this->roles['staf_akademik']->id);
});

test('kaprodi untuk prodi lain tetap bisa diberikan', function () {
    buatUser('kaprodi', ['program_studi_id' => $this->prodiA->id]);
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", [
            'role_id' => $this->roles['kaprodi']->id,
            'program_studi_id' => $this->prodiB->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.role.name', 'kaprodi');
});

test('kaprodi tanpa prodi ditolak 422', function () {
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", ['role_id' => $this->roles['kaprodi']->id])
        ->assertStatus(422);
});

test('kadep dan manit hanya boleh dipegang satu user aktif', function (string $jabatan) {
    buatUser($jabatan);
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", ['role_id' => $this->roles[$jabatan]->id])
        ->assertStatus(422);
})->with(['kadep', 'manit']);

test('jabatan yang dipegang user nonaktif bisa diberikan ke user lain', function () {
    buatUser('kadep', ['is_active' => false]);
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", ['role_id' => $this->roles['kadep']->id])
        ->assertOk();
});

// --- SA-02: periode berjalan (K-35) ---

test('pergantian jabatan ditolak selama periode berjalan', function () {
    bukaPeriode();
    $calon = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", ['role_id' => $this->roles['kadep']->id])
        ->assertStatus(409);
});

test('melepas jabatan dan memindah prodi kaprodi ditolak selama periode berjalan', function () {
    bukaPeriode();
    $kaprodi = buatUser('kaprodi', ['program_studi_id' => $this->prodiA->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$kaprodi->id}", ['role_id' => $this->roles['staf_akademik']->id])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$kaprodi->id}", ['program_studi_id' => $this->prodiB->id])
        ->assertStatus(409);
});

test('perubahan role non jabatan tetap bisa selama periode berjalan', function () {
    bukaPeriode();
    $user = buatUser('mahasiswa');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$user->id}", ['role_id' => $this->roles['staf_akademik']->id])
        ->assertOk();
});

test('user tidak bisa diubah menjadi mahasiswa lewat edit pengguna', function () {
    $user = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$user->id}", ['role_id' => $this->roles['mahasiswa']->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role_id']);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$user->id}", ['role_ids' => [$this->roles['mahasiswa']->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role_ids.0']);

    expect($user->fresh()->role_id)->toBe($this->roles['staf_akademik']->id);
});

test('mahasiswa tetap bisa diedit dengan role mahasiswa yang sama', function () {
    $mahasiswa = buatUser('mahasiswa');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$mahasiswa->id}", [
            'role_id' => $this->roles['mahasiswa']->id,
            'program_studi_id' => $this->prodiA->id,
        ])
        ->assertOk();

    expect($mahasiswa->fresh()->program_studi_id)->toBe($this->prodiA->id);
});

// --- SA-02/SA-03: super admin terakhir (K-32) ---

test('super admin terakhir tidak bisa diubah role, dinonaktifkan, atau dihapus', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$this->admin->id}", ['role_id' => $this->roles['staf_akademik']->id])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$this->admin->id}/status", ['is_active' => false])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$this->admin->id}")
        ->assertStatus(409);

    expect($this->admin->fresh())
        ->role_id->toBe($this->roles['super_admin']->id)
        ->is_active->toBeTrue();
});

test('super admin nonaktif tidak dihitung sebagai super admin lain', function () {
    buatUser('super_admin', ['is_active' => false]);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$this->admin->id}/status", ['is_active' => false])
        ->assertStatus(409);
});

test('super admin bisa dinonaktifkan kalau masih ada super admin aktif lain', function () {
    $adminLain = buatUser('super_admin');

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$adminLain->id}/status", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);
});

// --- Role ganda staf akademik + super admin ---

test('super admin bisa menambahkan role staf akademik ke dirinya sendiri', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$this->admin->id}", [
            'role_ids' => [$this->roles['super_admin']->id, $this->roles['staf_akademik']->id],
        ])
        ->assertOk()
        ->assertJsonPath('data.role.name', 'super_admin');

    $roles = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/users/{$this->admin->id}")
        ->assertOk()
        ->json('data.roles.*.name');

    expect($roles)->toEqualCanonicalizing(['super_admin', 'staf_akademik']);
});

test('staf yang ditunjuk super admin mendapat akses admin dan tetap staf', function () {
    $staf = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/admin/users', [
            'nama' => 'Staf Baru',
            'email' => 'staf.baru@example.com',
            'role_ids' => [$this->roles['staf_akademik']->id, $this->roles['super_admin']->id],
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data.roles');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$staf->id}", [
            'role_ids' => [$this->roles['staf_akademik']->id, $this->roles['super_admin']->id],
        ])
        ->assertOk();

    $staf->refresh();

    expect($staf->isSuperAdmin())->toBeTrue()
        ->and($staf->isStafAkademik())->toBeTrue();

    $this->actingAs($staf, 'sanctum')->getJson('/api/admin/users')->assertOk();
});

test('role ganda selain staf akademik dan super admin ditolak 422', function () {
    $staf = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$staf->id}", [
            'role_ids' => [$this->roles['staf_akademik']->id, $this->roles['kaprodi']->id],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('role_ids');

    expect($staf->fresh()->namaRole())->toBe(['staf_akademik']);
});

test('super admin terakhir harus menunjuk super admin lain sebelum melepas role super admin', function () {
    $this->admin->roles()->attach($this->roles['staf_akademik']);
    $staf = buatUser('staf_akademik');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$this->admin->id}", ['role_ids' => [$this->roles['staf_akademik']->id]])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Super admin terakhir tidak dapat melepas role super admin. Tunjuk staf lain menjadi super admin terlebih dahulu.');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$staf->id}", [
            'role_ids' => [$this->roles['staf_akademik']->id, $this->roles['super_admin']->id],
        ])
        ->assertOk();

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$this->admin->id}", ['role_ids' => [$this->roles['staf_akademik']->id]])
        ->assertOk()
        ->assertJsonPath('data.role.name', 'staf_akademik')
        ->assertJsonCount(1, 'data.roles');

    app('auth')->forgetGuards();

    $mantanAdmin = $this->admin->fresh();

    $this->actingAs($mantanAdmin, 'sanctum')->getJson('/api/admin/users')->assertForbidden();
    $this->actingAs($mantanAdmin, 'sanctum')->getJson('/api/staf-akademik/dashboard')->assertOk();
});

// --- SA-03: nonaktif dan hapus ---

test('menonaktifkan akun mencabut token dan dicatat di riwayat', function () {
    $staf = buatUser('staf_akademik');
    $token = $staf->createToken('auth_token')->plainTextToken;

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$staf->id}/status", ['is_active' => false])
        ->assertOk();

    expect($staf->tokens()->count())->toBe(0)
        ->and(RiwayatPerubahan::where('target_user_id', $staf->id)->exists())->toBeTrue();

    app('auth')->forgetGuards();

    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});

test('pejabat tidak bisa dinonaktifkan atau dihapus selama periode berjalan', function () {
    bukaPeriode();
    $manit = buatUser('manit');

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$manit->id}/status", ['is_active' => false])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$manit->id}")
        ->assertStatus(409);
});

test('mengaktifkan kembali pejabat ditolak kalau jabatannya sudah dipegang orang lain', function () {
    $kadepLama = buatUser('kadep', ['is_active' => false]);
    buatUser('kadep');

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/users/{$kadepLama->id}/status", ['is_active' => true])
        ->assertStatus(422);
});

test('hapus permanen mencabut token', function () {
    $staf = buatUser('staf_akademik');
    $staf->createToken('auth_token');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$staf->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $staf->id, 'tokenable_type' => User::class]);
});

test('user yang sudah masuk berita acara terbit tidak bisa dihapus permanen', function () {
    $mahasiswa = buatUser('mahasiswa', ['program_studi_id' => $this->prodiA->id]);
    $event = YudisiumEvent::factory()->create(['is_active' => false]);
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'completed',
    ]);
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $this->prodiA->id,
        'diajukan_by' => $this->admin->id,
        'status' => 'completed',
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$mahasiswa->id}")
        ->assertStatus(409);

    $this->assertDatabaseHas('users', ['id' => $mahasiswa->id]);
});

// --- SA-04 ---

test('riwayat akun menampilkan 4 aktivitas terbaru sebagai pelaku maupun sasaran', function () {
    $staf = buatUser('staf_akademik');

    foreach (range(1, 3) as $urutan) {
        RiwayatPerubahan::factory()->create(['user_id' => $staf->id, 'ringkasan' => "pelaku {$urutan}", 'created_at' => now()->subMinutes(10 - $urutan)]);
    }
    foreach (range(1, 2) as $urutan) {
        RiwayatPerubahan::factory()->create(['user_id' => $this->admin->id, 'target_user_id' => $staf->id, 'ringkasan' => "sasaran {$urutan}", 'created_at' => now()->subMinutes(5 - $urutan)]);
    }
    RiwayatPerubahan::factory()->create(['user_id' => $this->admin->id, 'ringkasan' => 'tidak terkait']);

    $response = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/users/{$staf->id}/riwayat")
        ->assertOk()
        ->assertJsonCount(4, 'data');

    expect($response->json('data.*.ringkasan'))->toBe(['sasaran 2', 'sasaran 1', 'pelaku 3', 'pelaku 2']);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/users/{$staf->id}/riwayat?limit=10")
        ->assertJsonCount(5, 'data');
});

// --- Usulan T-18: jabatan unik di database ---

test('database menolak kaprodi aktif kedua untuk prodi yang sama (usulan T-18)', function () {
    buatUser('kaprodi', ['program_studi_id' => $this->prodiA->id]);

    expect(fn () => buatUser('kaprodi', ['program_studi_id' => $this->prodiA->id]))
        ->toThrow(QueryException::class);
});

test('database menolak kadep aktif kedua tapi menerima kadep nonaktif (usulan T-18)', function () {
    $kadep = buatUser('kadep');
    buatUser('kadep', ['is_active' => false]);

    expect(fn () => buatUser('kadep'))->toThrow(QueryException::class)
        ->and($kadep->fresh()->kunci_jabatan)->toBe('kadep');
});

// --- NIP pejabat ---

test('akun pejabat baru menyimpan NIP tanpa spasi', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/admin/users', [
            'nama' => 'Kadep Baru',
            'email' => 'kadep.baru@ugm.ac.id',
            'role_ids' => [$this->roles['kadep']->id],
            'nomor_induk' => '19821222 201610 1 001',
        ])
        ->assertCreated()
        ->assertJsonPath('data.nomor_induk', '198212222016101001');
});

test('akun pejabat baru tanpa NIP yang valid ditolak 422', function (string $jabatan, ?string $nip, string $pesan) {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/admin/users', [
            'nama' => 'Pejabat Baru',
            'email' => 'pejabat.baru@ugm.ac.id',
            'role_ids' => [$this->roles[$jabatan]->id],
            'program_studi_id' => $this->prodiA->id,
            'nomor_induk' => $nip,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nomor_induk' => $pesan]);

    $this->assertDatabaseMissing('users', ['email' => 'pejabat.baru@ugm.ac.id']);
})->with([
    'kaprodi kosong' => ['kaprodi', null, 'NIP wajib diisi untuk Kaprodi, Manit, dan Kadep.'],
    'manit kosong' => ['manit', null, 'NIP wajib diisi untuk Kaprodi, Manit, dan Kadep.'],
    'kadep kosong' => ['kadep', null, 'NIP wajib diisi untuk Kaprodi, Manit, dan Kadep.'],
    'kurang dari 18 angka' => ['kadep', '19821222', 'NIP harus terdiri dari 18 angka.'],
    'bukan angka' => ['kadep', 'STAFF-abcdefgh1234', 'NIP harus terdiri dari 18 angka.'],
]);

test('NIP yang sudah dipakai akun lain ditolak 422', function () {
    buatUser('staf_akademik', ['nomor_induk' => '198212222016101001']);
    $kadep = buatUser('kadep');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$kadep->id}", ['nomor_induk' => '198212222016101001'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nomor_induk' => 'NIP sudah dipakai akun lain.']);
});

test('NIP pejabat bisa dilengkapi selama periode berjalan dan tercatat di riwayat', function () {
    bukaPeriode();
    $kadep = buatUser('kadep', ['nomor_induk' => 'STAFF-abc12345']);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$kadep->id}", [
            'nama' => $kadep->nama,
            'role_ids' => [$this->roles['kadep']->id],
            'program_studi_id' => null,
            'nomor_induk' => '198212222016101001',
        ])
        ->assertOk()
        ->assertJsonPath('data.nomor_induk', '198212222016101001');

    $riwayat = RiwayatPerubahan::where('target_user_id', $kadep->id)->sole();

    expect($riwayat->ringkasan)->toBe("NIP {$kadep->nama} diubah")
        ->and($riwayat->detail()->sole()->only(['field', 'nilai_lama', 'nilai_baru']))->toBe([
            'field' => 'nomor_induk',
            'nilai_lama' => 'STAFF-abc12345',
            'nilai_baru' => '198212222016101001',
        ]);
});

test('akun mahasiswa dari login Google wajib diberi NIP saat dijadikan pejabat', function () {
    $calon = buatUser('mahasiswa', ['nomor_induk' => 'nama.orang']);
    $payload = ['role_ids' => [$this->roles['kadep']->id]];

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nomor_induk');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$calon->id}", [...$payload, 'nomor_induk' => '198212222016101001'])
        ->assertOk()
        ->assertJsonPath('data.role.name', 'kadep')
        ->assertJsonPath('data.nomor_induk', '198212222016101001');
});

test('NIM mahasiswa tidak bisa diubah dari manajemen pengguna', function () {
    $mahasiswa = buatUser('mahasiswa', ['nomor_induk' => '24/111111/SV/00001']);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$mahasiswa->id}", ['nomor_induk' => '198212222016101001'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nomor_induk');

    expect($mahasiswa->fresh()->nomor_induk)->toBe('24/111111/SV/00001');
});

test('NIP staf opsional dan nomor lamanya tetap kalau dikosongkan', function () {
    $staf = buatUser('staf_akademik', ['nomor_induk' => 'STAFF-abc12345']);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$staf->id}", ['nama' => 'Staf Ganti Nama', 'nomor_induk' => ''])
        ->assertOk()
        ->assertJsonPath('data.nama', 'Staf Ganti Nama')
        ->assertJsonPath('data.nomor_induk', 'STAFF-abc12345');
});
