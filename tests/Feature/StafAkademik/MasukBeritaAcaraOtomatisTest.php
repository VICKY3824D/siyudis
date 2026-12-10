<?php

use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->prodi = ProgramStudi::factory()->create();
    $this->event = YudisiumEvent::factory()->create();

    $mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $this->prodi->id,
    ]);
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'checking_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id, 'status_bebas_pelanggaran' => true]);
});

function buatBa(string $status): BeritaAcara
{
    return BeritaAcara::factory()->create([
        'yudisium_event_id' => test()->event->id,
        'program_studi_id' => test()->prodi->id,
        'diajukan_by' => test()->staf->id,
        'status' => $status,
    ]);
}

test('tandai benar memasukkan mahasiswa ke draft BA prodinya (usulan T-29)', function () {
    $draft = buatBa('draft');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk()
        ->assertJsonPath('data.berita_acara_id', $draft->id);

    expect($draft->pengajuan()->pluck('pengajuan_yudisium.id')->all())->toBe([$this->pengajuan->id]);
});

test('mahasiswa tidak dimasukkan ke BA yang sudah diajukan (usulan T-29)', function () {
    $diajukan = buatBa('diajukan');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk()
        ->assertJsonPath('data.berita_acara_id', null);

    expect($diajukan->pengajuan()->count())->toBe(0);
});

test('mahasiswa yang sudah otomatis masuk draft BA tetap bisa diajukan (usulan T-29)', function () {
    buatBa('draft');

    $this->actingAs($this->staf, 'sanctum')->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara', [
            'yudisium_event_id' => $this->event->id,
            'program_studi_id' => $this->prodi->id,
            'pengajuan_ids' => [$this->pengajuan->id],
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'diajukan')
        ->assertJsonCount(1, 'data.pengajuan');
});

test('tandai benar juga memasukkan mahasiswa ke BA yang sedang dikembalikan pejabat (usulan T-27)', function () {
    $ditolak = buatBa('ditolak');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk()
        ->assertJsonPath('data.berita_acara_id', $ditolak->id);
});
