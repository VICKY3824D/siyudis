<?php

use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\Form;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Create roles
    $this->roleMahasiswa = Role::create(['name' => 'mahasiswa', 'is_system' => true]);
    $this->roleStafAkademik = Role::create(['name' => 'staf_akademik', 'is_system' => true]);

    // Create program studi
    $this->prodi = ProgramStudi::create(['nama_prodi' => 'Teknik Informatika']);

    // Create users
    $this->mahasiswa = User::create([
        'nomor_induk' => 'MHS-001',
        'nama' => 'Mahasiswa Test',
        'email' => 'mahasiswa@test.com',
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi->id,
    ]);

    $this->stafAkademik = User::create([
        'nomor_induk' => 'STAFF-001',
        'nama' => 'Staf Akademik Test',
        'email' => 'staff@test.com',
        'role_id' => $this->roleStafAkademik->id,
        'program_studi_id' => $this->prodi->id,
    ]);

    // Create form and event
    $this->form = Form::create([
        'nama_form' => 'Form Yudisium',
        'deskripsi' => 'Form untuk yudisium',
    ]);

    $this->event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium 2026',
        'periode' => 'Genap 2025/2026',
        'tgl_buka' => now()->subDays(5),
        'tgl_tutup' => now()->addDays(10),
        'tgl_yudisium' => now()->addDays(20),
        'is_active' => true,
    ]);

    // Create pengajuan
    $this->pengajuan = PengajuanYudisium::create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'submitted',
        'submitted_at' => now(),
    ]);
});

test('staf akademik can view dashboard with filters', function () {
    Sanctum::actingAs($this->stafAkademik);

    $response = $this->getJson('/api/staf-akademik/pengajuan?status=submitted&program_studi_id='.$this->prodi->id);

    $response->assertStatus(200)
        ->assertJson(['status' => 'success'])
        ->assertJsonStructure(['status', 'data' => ['data']]);
});

test('staf akademik can view pengajuan detail', function () {
    Sanctum::actingAs($this->stafAkademik);

    $response = $this->getJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id);

    $response->assertStatus(200)
        ->assertJson(['status' => 'success'])
        ->assertJsonFragment(['id' => $this->pengajuan->id]);
});

test('staf akademik can input penilaian data', function () {
    Sanctum::actingAs($this->stafAkademik);

    $payload = [
        'ipk' => 3.75,
        'persen_nilai_d' => 5.50,
        'sks_ditempuh' => 144,
        'similarity_index' => 15.25,
        'skor_bahasa_inggris' => 550,
        'sertifikat_level' => 'Intermediate',
        'status_judul_pa' => 'disetujui',
        'sertifikat_kompetensi' => 'Data Science',
        'status_bebas_pelanggaran' => true,
    ];

    $response = $this->putJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/penilaian', $payload);

    $response->assertStatus(200)
        ->assertJson(['status' => 'success'])
        ->assertJsonFragment(['ipk' => 3.75]);

    $this->assertDatabaseHas('data_berita_acara_mahasiswa', [
        'pengajuan_id' => $this->pengajuan->id,
        'ipk' => 3.75,
    ]);

    // Status berubah dari submitted -> checking_akademik
    $this->assertDatabaseHas('pengajuan_yudisium', [
        'id' => $this->pengajuan->id,
        'status' => 'checking_akademik',
    ]);
});

test('cannot input penilaian when status is invalid', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->pengajuan->update(['status' => 'final_checked_akademik']);

    $payload = [
        'ipk' => 3.75,
        'persen_nilai_d' => 5.50,
        'sks_ditempuh' => 144,
        'similarity_index' => 15.25,
        'skor_bahasa_inggris' => 550,
        'status_judul_pa' => 'disetujui',
        'status_bebas_pelanggaran' => true,
    ];

    $response = $this->putJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/penilaian', $payload);

    $response->assertStatus(409)
        ->assertJson(['status' => 'error']);
});

test('mahasiswa cannot access staf akademik endpoints', function () {
    Sanctum::actingAs($this->mahasiswa);

    $response = $this->getJson('/api/staf-akademik/pengajuan');

    $response->assertStatus(403)
        ->assertJson(['message' => 'Forbidden']);
});

test('staf akademik can checklist pengajuan', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->pengajuan->update(['status' => 'checking_akademik']);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'status_bebas_pelanggaran' => true,
    ]);

    $response = $this->postJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/checklist');

    $response->assertStatus(200)
        ->assertJson(['status' => 'success']);

    $this->assertDatabaseHas('pengajuan_yudisium', [
        'id' => $this->pengajuan->id,
        'status' => 'verified_akademik',
        'checked_akademik_by' => $this->stafAkademik->id,
    ]);
});

test('returns 409 on checklist when mahasiswa is not bebas pelanggaran', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->pengajuan->update(['status' => 'checking_akademik']);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'status_bebas_pelanggaran' => false,
    ]);

    $response = $this->postJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/checklist');

    $response->assertConflict()
        ->assertJson([
            'status' => 'error',
            'message' => 'Mahasiswa belum bebas pelanggaran (misalnya sedang skorsing), pengajuan tidak dapat di-checklist.',
        ]);

    $this->assertDatabaseHas('pengajuan_yudisium', [
        'id' => $this->pengajuan->id,
        'status' => 'checking_akademik',
        'checked_akademik_by' => null,
    ]);
});

test('allows checklist when mahasiswa is bebas pelanggaran', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->pengajuan->update(['status' => 'checking_akademik']);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'status_bebas_pelanggaran' => true,
    ]);

    $response = $this->postJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/checklist');

    $response->assertOk();
    expect($this->pengajuan->fresh()->status)->toBe('verified_akademik');
});

test('staf bisa memverifikasi hanya dengan predikat, atribut lain menyusul di draft BA', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->putJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/penilaian', ['predikat' => 'Cumlaude'])
        ->assertOk();

    $this->postJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/checklist')->assertOk();

    $penilaian = $this->pengajuan->fresh()->dataBeritaAcara;
    expect($penilaian->predikat)->toBe('Cumlaude')
        ->and($penilaian->sks_ditempuh)->toBeNull()
        ->and($penilaian->isLengkap())->toBeFalse();
});

test('atribut yang tidak dikirim tidak menimpa isian staf sebelumnya', function () {
    Sanctum::actingAs($this->stafAkademik);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id, 'sks_ditempuh' => 146]);

    $this->putJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/penilaian', ['predikat' => 'Cumlaude'])
        ->assertOk();

    expect($this->pengajuan->fresh()->dataBeritaAcara->sks_ditempuh)->toBe(146);
});

test('atribut yang diisi tetap divalidasi formatnya', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->putJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/penilaian', [
        'predikat' => 'Cumlaude',
        'ipk' => 5,
        'status_judul_pa' => 'mungkin',
    ])->assertUnprocessable()->assertJsonValidationErrors(['ipk', 'status_judul_pa']);
});

test('cannot checklist before penilaian is filled', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->pengajuan->update(['status' => 'submitted']);

    $response = $this->postJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id.'/checklist');

    $response->assertStatus(409)
        ->assertJson(['status' => 'error']);
});

test('daftar pengajuan staf menyertakan predikat kelulusan yang diisi staf', function () {
    Sanctum::actingAs($this->stafAkademik);

    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'predikat' => 'Dengan Pujian (Cumlaude)',
    ]);

    $this->getJson('/api/staf-akademik/pengajuan')
        ->assertOk()
        ->assertJsonPath('data.data.0.penilaian.predikat_kelulusan', 'Dengan Pujian (Cumlaude)');
});

test('daftar pengajuan staf menyertakan atribut berita acara di penilaian', function () {
    Sanctum::actingAs($this->stafAkademik);

    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'ipk' => 3.62,
        'sks_ditempuh' => 154,
        'similarity_index' => 9,
    ]);

    $this->getJson('/api/staf-akademik/pengajuan')
        ->assertOk()
        ->assertJsonPath('data.data.0.penilaian.ipk', '3.62')
        ->assertJsonPath('data.data.0.penilaian.sks_ditempuh', 154)
        ->assertJsonPath('data.data.0.penilaian.similarity_index', '9.00');
});

test('detail pengajuan staf menyertakan atribut penilaian yang dibaca FE saat verifikasi', function () {
    Sanctum::actingAs($this->stafAkademik);

    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'sks_ditempuh' => 146,
        'status_judul_pa' => 'disetujui',
    ]);

    $this->getJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id)
        ->assertOk()
        ->assertJsonPath('data.penilaian.sks_ditempuh', 146)
        ->assertJsonPath('data.penilaian.status_judul_pa', 'disetujui');
});

test('detail pengajuan staf mengirim penilaian kosong sebelum atribut diisi', function () {
    Sanctum::actingAs($this->stafAkademik);

    $this->getJson('/api/staf-akademik/pengajuan/'.$this->pengajuan->id)
        ->assertOk()
        ->assertJsonPath('data.penilaian', null);
});

test('daftar pengajuan staf menyertakan catatan pejabat saat berita acara dikembalikan', function () {
    Sanctum::actingAs($this->stafAkademik);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->stafAkademik->id,
        'status' => BeritaAcara::STATUS_DITOLAK,
        'catatan_revisi_internal' => 'IPK mahasiswa belum sesuai transkrip.',
    ]);
    $beritaAcara->pengajuan()->attach($this->pengajuan->id);

    $this->getJson('/api/staf-akademik/pengajuan')
        ->assertOk()
        ->assertJsonPath('data.data.0.catatan_revisi_internal', 'IPK mahasiswa belum sesuai transkrip.');
});

test('catatan pejabat tidak dilampirkan selama berita acara belum dikembalikan', function () {
    Sanctum::actingAs($this->stafAkademik);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->stafAkademik->id,
        'status' => 'diajukan',
        'catatan_revisi_internal' => 'Catatan cycle lama.',
    ]);
    $beritaAcara->pengajuan()->attach($this->pengajuan->id);

    $this->getJson('/api/staf-akademik/pengajuan')
        ->assertOk()
        ->assertJsonPath('data.data.0.catatan_revisi_internal', null);
});
