<?php

use App\Models\BeritaAcara;
use App\Models\Form;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $this->superAdminRole = Role::factory()->create(['name' => 'super_admin']);
    $this->mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $this->stafAkademik = User::factory()->create(['role_id' => $this->stafAkademikRole->id]);
    $this->superAdmin = User::factory()->create(['role_id' => $this->superAdminRole->id]);

    $this->prodi = ProgramStudi::factory()->create();
    $this->form = Form::factory()->create();
    $this->event = YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'periode' => '2026/2027',
    ]);
});

test('staf akademik dapat update berita acara', function () {
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->stafAkademik->id,
    ]);

    $response = $this->actingAs($this->stafAkademik, 'sanctum')
        ->patchJson("/api/staf-akademik/berita-acara/{$beritaAcara->id}", [
            'nomor_surat' => 'BA/001/2026',
            'tanggal_surat' => '2026-10-10',
            'periode' => 'Genap 2025/2026',
        ]);

    $response->assertStatus(200)
        ->assertJson(['status' => 'success']);

    $beritaAcara->refresh();
    expect($beritaAcara->nomor_surat)->toBe('BA/001/2026');
    expect($beritaAcara->tanggal_surat->format('Y-m-d'))->toBe('2026-10-10');
    expect($beritaAcara->periode)->toBe('Genap 2025/2026');
});

test('BA tidak bisa lagi dibuat atau diajukan lewat endpoint store', function () {
    $this->actingAs($this->stafAkademik, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara', [
            'yudisium_event_id' => $this->event->id,
            'program_studi_id' => $this->prodi->id,
            'pengajuan_ids' => [1],
        ])
        ->assertMethodNotAllowed();

    expect(BeritaAcara::count())->toBe(0);
});
