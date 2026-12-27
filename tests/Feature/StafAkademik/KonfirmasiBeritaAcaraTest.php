<?php

use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use App\Services\BeritaAcaraBuilder;
use App\Services\KonfirmasiBeritaAcaraService;

beforeEach(function () {
    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->prodi = ProgramStudi::factory()->create();
    $this->event = YudisiumEvent::factory()->create();

    $this->beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->staf->id,
        'diajukan_at' => null,
        'status' => 'draft',
        'nomor_surat' => '001/BA/TRPL/2026',
        'tanggal_surat' => '2026-11-03',
    ]);

    $this->mahasiswa = User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'program_studi_id' => $this->prodi->id]);
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'final_checked_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $this->pengajuan->id,
        'predikat' => 'Sangat Memuaskan',
        'jenis_tes_bahasa_inggris' => 'TOEFL',
        'status_kode_etik' => 'Bersih',
    ]);
    $this->beritaAcara->pengajuan()->attach($this->pengajuan->id);
});

function statusKonfirmasi(): ?string
{
    return test()->beritaAcara->pengajuan()->first()->pivot->status_konfirmasi;
}

function kirimDraft(): void
{
    test()->actingAs(test()->staf, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara/'.test()->beritaAcara->id.'/kirim-draft')
        ->assertOk();
}

test('kirim draft membuat semua mahasiswa berstatus menunggu dan menyimpan waktu kirim (STF-15)', function () {
    kirimDraft();

    expect(statusKonfirmasi())->toBe('menunggu')
        ->and($this->beritaAcara->fresh()->draft_dikirim_at)->not->toBeNull();
});

test('mahasiswa belum bisa konfirmasi sebelum draft dikirim (MHS-09)', function () {
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/konfirmasi')
        ->assertStatus(409);
});

test('mahasiswa mengonfirmasi datanya di draft BA (MHS-09)', function () {
    kirimDraft();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/konfirmasi')
        ->assertOk();

    expect(statusKonfirmasi())->toBe('dikonfirmasi');

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me/berita-acara')
        ->assertJsonPath('data.status_konfirmasi', 'dikonfirmasi')
        ->assertJsonMissingPath('data.mahasiswa.0.catatan_revisi');
});

test('catatan revisi mahasiswa diteruskan ke staf (MHS-08, STF-13)', function () {
    kirimDraft();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/catatan-revisi', ['catatan' => 'IPK saya 3.75', 'pernyataan' => true])
        ->assertOk();

    expect(statusKonfirmasi())->toBe('perlu_revisi');

    $this->actingAs($this->staf, 'sanctum')
        ->getJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/catatan")
        ->assertJsonPath('data.catatan_mahasiswa.0.catatan', 'IPK saya 3.75');
});

test('catatan revisi ditolak setelah mahasiswa konfirmasi (K-07)', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/catatan-revisi', ['catatan' => 'telat', 'pernyataan' => true])
        ->assertStatus(409);
});

test('perubahan data penilaian oleh staf mereset konfirmasi mahasiswa (K-36)', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/catatan-revisi', ['catatan' => 'IPK salah', 'pernyataan' => true]);

    $this->actingAs($this->staf, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/penilaian", [
            ...DataBeritaAcaraMahasiswa::first()->only(['persen_nilai_d', 'sks_ditempuh', 'similarity_index', 'skor_bahasa_inggris', 'status_bebas_pelanggaran']),
            'ipk' => 3.75,
            'status_judul_pa' => 'disetujui',
        ])
        ->assertOk();

    expect(statusKonfirmasi())->toBe('menunggu');
});

test('BA tidak bisa dikirim ke Kaprodi sebelum semua mahasiswa konfirmasi (STF-16)', function () {
    kirimDraft();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertUnprocessable()
        ->assertJsonCount(1, 'masalah');

    expect($this->beritaAcara->fresh()->status)->toBe('draft');
});

test('BA dikirim ke Kaprodi setelah atribut lengkap dan semua konfirmasi (STF-16)', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertOk()
        ->assertJsonPath('data.status', 'diajukan');

    expect($this->beritaAcara->fresh()->diajukan_at)->not->toBeNull();
});

test('BA bisa dikirim ke Kaprodi sebelum nomor dan tanggal dokumen diisi, mengikuti alur FE', function () {
    $this->beritaAcara->update(['nomor_surat' => null, 'tanggal_surat' => null]);
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertOk()
        ->assertJsonPath('data.status', 'diajukan');

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}", ['nomor_surat' => '003/BA/TRPL/2026', 'tanggal_surat' => '2026-11-12'])
        ->assertOk();

    expect($this->beritaAcara->fresh()->nomor_surat)->toBe('003/BA/TRPL/2026');
});

function ubahIpk(float $ipk)
{
    return test()->actingAs(test()->staf, 'sanctum')
        ->putJson('/api/staf-akademik/pengajuan/'.test()->pengajuan->id.'/penilaian', [
            ...DataBeritaAcaraMahasiswa::first()->only(['persen_nilai_d', 'sks_ditempuh', 'similarity_index', 'skor_bahasa_inggris', 'status_bebas_pelanggaran']),
            'ipk' => $ipk,
            'status_judul_pa' => 'disetujui',
        ]);
}

test('staf masih bisa mengubah data yang sudah dikonfirmasi selama BA belum diajukan, dan konfirmasinya direset', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    ubahIpk(3.5)->assertOk();

    expect(statusKonfirmasi())->toBe('menunggu')
        ->and($this->pengajuan->fresh()->status)->toBe('waiting_student_confirmation');
});

test('data mahasiswa tidak bisa diubah setelah BA diajukan ke Kaprodi', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();
    $this->beritaAcara->update(['status' => 'submitted']);

    ubahIpk(3.5)->assertStatus(409);

    expect(statusKonfirmasi())->toBe('dikonfirmasi');
});

test('draft konfirmasi dan pratinjau mahasiswa hanya berisi data dirinya sendiri sebelum BA terbit', function () {
    $lain = User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'program_studi_id' => $this->prodi->id, 'nama' => 'Mahasiswa Lain Rahasia']);
    $pengajuanLain = PengajuanYudisium::factory()->create(['user_id' => $lain->id, 'yudisium_event_id' => $this->event->id, 'status' => 'final_checked_akademik']);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuanLain->id]);
    $this->beritaAcara->pengajuan()->attach($pengajuanLain->id);
    kirimDraft();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me/berita-acara')
        ->assertOk()
        ->assertJsonCount(1, 'data.mahasiswa')
        ->assertJsonPath('data.mahasiswa.0.pengajuan_id', $this->pengajuan->id);

    $pratinjau = $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson("/api/berita-acara/{$this->beritaAcara->id}/preview")
        ->assertOk()
        ->assertJsonPath('data.jumlah_mahasiswa', 1);

    expect($pratinjau->json('data.html'))->not->toContain('Mahasiswa Lain Rahasia');

    $this->actingAs($this->staf, 'sanctum')
        ->getJson("/api/berita-acara/{$this->beritaAcara->id}/preview")
        ->assertJsonPath('data.jumlah_mahasiswa', 2);
});

test('saat BA ditolak pejabat, staf boleh mengubah data dan konfirmasinya direset (usulan T-30)', function () {
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();
    $this->beritaAcara->update(['status' => 'ditolak']);

    ubahIpk(3.5)->assertOk();

    expect(statusKonfirmasi())->toBe('menunggu');
});

test('nomor, tanggal, dan periode bisa dikirim bersama ajukan dan disimpan sekaligus', function () {
    $this->beritaAcara->update(['nomor_surat' => null, 'tanggal_surat' => null]);
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan", [
            'nomor_surat' => '002/BA/TRPL/2026',
            'tanggal_surat' => '2026-11-10',
            'periode' => 'November 2026',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'diajukan');

    $beritaAcara = $this->beritaAcara->fresh();
    expect($beritaAcara->nomor_surat)->toBe('002/BA/TRPL/2026')
        ->and($beritaAcara->tanggal_surat->toDateString())->toBe('2026-11-10')
        ->and($beritaAcara->periode)->toBe('November 2026')
        ->and(RiwayatPerubahan::where('jenis', 'perubahan_data')->where('berita_acara_id', $beritaAcara->id)->exists())->toBeTrue();
});

test('nomor yang dikirim bersama ajukan batal disimpan kalau BA belum bisa diajukan', function () {
    kirimDraft();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan", ['nomor_surat' => '002/BA/TRPL/2026'])
        ->assertUnprocessable()
        ->assertJsonCount(1, 'masalah');

    expect($this->beritaAcara->fresh())
        ->status->toBe('draft')
        ->nomor_surat->toBe('001/BA/TRPL/2026');
});

test('ajukan dengan nomor yang sudah dipakai BA lain ditolak', function () {
    BeritaAcara::factory()->create(['nomor_surat' => '009/BA/TRI/2026', 'diajukan_by' => $this->staf->id]);
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan", ['nomor_surat' => '009/BA/TRI/2026'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nomor_surat' => 'Nomor surat sudah dipakai berita acara lain.']);

    expect($this->beritaAcara->fresh()->status)->toBe('draft');
});

test('template BA dikunci saat diajukan ke Kaprodi; BA yang ditolak kembali memakai template terbaru', function () {
    $this->prodi->update(['berita_acara_template' => '<p>Template lama {{prodi}}</p>', 'berita_acara_template_versi' => 1]);
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertOk()
        ->assertJsonMissingPath('data.template_html');

    $this->prodi->update(['berita_acara_template' => '<p>Template baru {{prodi}}</p>', 'berita_acara_template_versi' => 2]);
    $builder = app(BeritaAcaraBuilder::class);

    expect($builder->build($this->beritaAcara->fresh()))->toContain('Template lama')
        ->and($this->beritaAcara->fresh()->template_versi)->toBe(1);

    $this->beritaAcara->update(['status' => 'ditolak']);

    expect($builder->build($this->beritaAcara->fresh()))->toContain('Template baru');
});

test('BA tidak bisa dikirim ke Kaprodi kalau NIP pejabat pengesah belum diisi', function () {
    $roleKaprodi = Role::factory()->create(['name' => 'kaprodi']);
    $kaprodi = User::factory()->create(['role_id' => $roleKaprodi->id, 'program_studi_id' => $this->prodi->id, 'nama' => 'Budi', 'nomor_induk' => 'STAFF-budi1234']);
    User::factory()->create(['role_id' => $roleKaprodi->id, 'program_studi_id' => ProgramStudi::factory()->create()->id, 'nama' => 'Prodi Lain', 'nomor_induk' => 'STAFF-lain1234']);
    User::factory()->create(['role_id' => Role::factory()->create(['name' => 'manit'])->id, 'nama' => 'Sari']);
    $kadep = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kadep'])->id, 'nama' => 'Tono', 'nomor_induk' => 'tono']);
    kirimDraft();
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Berita acara belum bisa dikirim ke Kaprodi. NIP belum diisi untuk Budi (Kaprodi), Tono (Kadep). Hubungi super admin.');

    expect($this->beritaAcara->fresh()->status)->toBe('draft')
        ->and(app(KonfirmasiBeritaAcaraService::class)->siapDiajukan($this->beritaAcara->fresh()))->toBeFalse();

    $kaprodi->update(['nomor_induk' => '198212222016101001']);
    $kadep->update(['nomor_induk' => '198212222016101002']);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertOk();
});
