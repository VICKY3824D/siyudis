<?php

use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\TandaTangan;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->kaprodi = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kaprodi'])->id]);
    $this->manit = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'manit'])->id]);
    $this->kadep = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kadep'])->id]);
    TandaTangan::create(['user_id' => $this->kadep->id, 'file_path' => 'tanda-tangan/kadep.png']);
    Storage::disk('public')->put('tanda-tangan/kadep.png', 'ttd');

    $this->prodi = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi A']);
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $this->prodi->id,
    ]);
    $event = YudisiumEvent::factory()->create();
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $this->ba = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'approved_manit',
        'nomor_surat' => '10003/UN1/SV.2.6/DTEDI/PK.04.00/2026',
    ]);
    $this->ba->pengajuan()->attach($pengajuan->id);

    foreach (['kaprodi' => $this->kaprodi, 'manit' => $this->manit] as $role => $approver) {
        BeritaAcaraApproval::factory()->create([
            'berita_acara_id' => $this->ba->id,
            'role' => $role,
            'user_id' => $approver->id,
            'approver_nama' => $approver->nama,
        ]);
    }
});

function terbitkanLewatKadep(): BeritaAcara
{
    test()->actingAs(test()->kadep, 'sanctum')
        ->patchJson('/api/kadep/berita-acara/'.test()->ba->id.'/approve')
        ->assertOk();

    return test()->ba->fresh();
}

test('BA terbit otomatis setelah approval Kadep dan PDF final disimpan (STF-17, K-13)', function () {
    $ba = terbitkanLewatKadep();

    expect($ba->status)->toBe('completed')
        ->and($ba->terbit_at)->not->toBeNull()
        ->and($ba->pdf_path)->not->toBeNull();
    Storage::disk('local')->assertExists($ba->pdf_path);
});

test('unduhan BA terbit memakai file final, tidak dirender ulang (N-03)', function () {
    $ba = terbitkanLewatKadep();
    Storage::disk('local')->put($ba->pdf_path, '%PDF-final-tersimpan');
    $this->prodi->update(['berita_acara_template' => '<p>template baru {{prodi}}</p>']);

    $response = $this->actingAs($this->staf, 'sanctum')
        ->get("/api/berita-acara/{$ba->id}/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->streamedContent())->toBe('%PDF-final-tersimpan');
});

test('nama file unduhan memuat kode prodi dan tanggal yudisium', function () {
    $this->prodi->update(['nama_prodi' => 'Teknologi Rekayasa Instrumentasi dan Kontrol (TRIK)']);
    $this->ba->yudisiumEvent->update(['tgl_yudisium' => '2026-06-30 09:00:00']);
    $namaFile = fn (): string => $this->actingAs($this->staf, 'sanctum')
        ->get("/api/berita-acara/{$this->ba->id}/export")
        ->assertOk()
        ->assertHeader('Access-Control-Expose-Headers', 'Content-Disposition')
        ->headers->get('Content-Disposition');

    expect($namaFile())->toContain('filename="Draft Berita Acara Yudisium TRIK - 30 Juni 2026.pdf"');

    terbitkanLewatKadep();

    expect($namaFile())->toContain('filename="Berita Acara Yudisium TRIK - 30 Juni 2026.pdf"');
});

test('mahasiswa mengunduh BA resmi setelah terbit (MHS-10)', function () {
    $ba = terbitkanLewatKadep();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me/berita-acara')
        ->assertJsonPath('data.bisa_diunduh', true);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->get("/api/berita-acara/{$ba->id}/export")
        ->assertOk();
});

test('BA terbit dikunci dari perubahan nomor dan tanggal (STF-09, K-37)', function () {
    $ba = terbitkanLewatKadep();

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/berita-acara/{$ba->id}", ['nomor_surat' => '99/BA/2026'])
        ->assertStatus(409);
});

test('arsip BA terbit bisa dibuka pejabat (APR-06)', function () {
    terbitkanLewatKadep();

    $this->actingAs($this->kadep, 'sanctum')
        ->getJson('/api/kadep/berita-acara?status=completed')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonMissingPath('data.data.0.pdf_path');
});

test('Manit tidak bisa membuka PDF BA yang belum sampai tahapnya', function () {
    $this->ba->update(['status' => 'diajukan']);

    $this->actingAs($this->manit, 'sanctum')
        ->getJson("/api/berita-acara/{$this->ba->id}/preview")
        ->assertForbidden();
});

test('BA terbit menyimpan versi template yang dipakai (K-23, usulan K-19)', function () {
    $this->prodi->update(['berita_acara_template_versi' => 3]);

    $ba = terbitkanLewatKadep();
    $this->prodi->update(['berita_acara_template_versi' => 4]);

    expect($ba->fresh()->template_versi)->toBe(3);
});
