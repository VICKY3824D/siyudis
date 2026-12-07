<?php

use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->prodiA = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi A']);
    $this->prodiB = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi B']);
});

function pengajuanDi(YudisiumEvent $event, ProgramStudi $prodi, string $status): PengajuanYudisium
{
    return PengajuanYudisium::factory()->create([
        'user_id' => User::factory()->create(['role_id' => test()->roleMahasiswa->id, 'program_studi_id' => $prodi->id])->id,
        'yudisium_event_id' => $event->id,
        'status' => $status,
    ]);
}

test('dashboard staf kosong kalau belum ada periode aktif (STF-01)', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/staf-akademik/dashboard')
        ->assertOk()
        ->assertJsonPath('data.periode', null);
});

test('dashboard staf merekap pengajuan, draft BA, dan status per prodi (STF-01)', function () {
    $event = YudisiumEvent::factory()->create(['is_active' => true]);
    $eventLama = YudisiumEvent::factory()->create(['is_active' => false]);

    pengajuanDi($event, $this->prodiA, 'submitted');
    pengajuanDi($event, $this->prodiA, 'checking_akademik');
    pengajuanDi($event, $this->prodiA, 'dikembalikan');
    pengajuanDi($eventLama, $this->prodiA, 'submitted');

    $siap = pengajuanDi($event, $this->prodiB, 'final_checked_akademik');
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $siap->id,
        'predikat' => 'Dengan Pujian',
        'jenis_tes_bahasa_inggris' => 'TOEFL',
        'status_kode_etik' => 'Bersih',
    ]);
    $ba = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $this->prodiB->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'draft',
        'draft_dikirim_at' => now(),
    ]);
    $ba->pengajuan()->attach($siap->id, ['status_konfirmasi' => 'dikonfirmasi']);

    $response = $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/staf-akademik/dashboard')
        ->assertOk()
        ->assertJsonPath('data.periode.id', $event->id)
        ->assertJsonPath('data.jumlah_pengajuan', 4)
        ->assertJsonPath('data.draft_berita_acara.jumlah', 1)
        ->assertJsonPath('data.draft_berita_acara.mahasiswa_total', 1)
        ->assertJsonPath('data.draft_berita_acara.mahasiswa_atribut_lengkap', 1)
        ->assertJsonPath('data.berita_acara_siap_diajukan', 1);

    $perProdi = collect($response->json('data.per_prodi'))->keyBy('nama_prodi');
    expect($perProdi['Prodi A'])->toMatchArray(['verif' => 2, 'tunggu' => 1, 'final' => 0])
        ->and($perProdi['Prodi B'])->toMatchArray(['verif' => 0, 'tunggu' => 0, 'final' => 1]);
});

test('mahasiswa tidak bisa membuka dashboard staf', function () {
    $mahasiswa = User::factory()->create(['role_id' => $this->roleMahasiswa->id]);

    $this->actingAs($mahasiswa, 'sanctum')
        ->getJson('/api/staf-akademik/dashboard')
        ->assertForbidden();
});
