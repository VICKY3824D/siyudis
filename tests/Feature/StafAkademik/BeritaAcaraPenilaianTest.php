<?php

use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->prodi = ProgramStudi::factory()->create();
    $this->event = YudisiumEvent::factory()->create();

    $this->beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'draft',
    ]);

    $this->mahasiswa = User::factory()->create([
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi->id,
        'nama' => 'Ani',
    ]);
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'final_checked_akademik',
    ]);
    $this->beritaAcara->pengajuan()->attach($this->pengajuan->id);
});

function penilaianLengkap(array $override = []): array
{
    return [
        'ipk' => 3.8,
        'persen_nilai_d' => 0,
        'sks_ditempuh' => 146,
        'predikat' => 'Dengan Pujian',
        'similarity_index' => 12,
        'jenis_tes_bahasa_inggris' => 'AcEPT',
        'skor_bahasa_inggris' => 520,
        'status_judul_pa' => 'disetujui',
        'judul_pa' => 'Sistem Informasi Yudisium',
        'sertifikat_kompetensi' => 'Junior Web Developer',
        'penerbit_sertifikat_kompetensi' => 'BNSP',
        'sertifikat_kegiatan' => [
            ['nama' => 'Gemastik', 'tingkat' => 'Nasional'],
            ['nama' => 'Hackathon', 'tingkat' => 'Internasional'],
        ],
        'status_kode_etik' => 'Tidak ada pelanggaran',
        'status_bebas_pelanggaran' => true,
        ...$override,
    ];
}

test('staf melengkapi atribut penilaian mahasiswa di draft BA (STF-12)', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/penilaian", penilaianLengkap())
        ->assertOk()
        ->assertJsonPath('data.predikat', 'Dengan Pujian')
        ->assertJsonPath('data.sertifikat_kegiatan.1.tingkat', 'Internasional')
        ->assertJsonPath('data.atribut_lengkap', true);

    expect($this->pengajuan->fresh()->status)->toBe('final_checked_akademik');
});

test('atribut dari form FE tanpa jenis tes bahasa Inggris dan status kode etik dihitung lengkap', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/penilaian", penilaianLengkap([
            'jenis_tes_bahasa_inggris' => null,
            'status_kode_etik' => null,
        ]))
        ->assertOk()
        ->assertJsonPath('data.atribut_lengkap', true);
});

test('penilaian ditolak saat BA sedang approval atau sudah terbit (STF-12, K-37)', function (string $status) {
    $this->beritaAcara->update(['status' => $status]);

    $this->actingAs($this->staf, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/penilaian", penilaianLengkap())
        ->assertStatus(409);
})->with(['diajukan', 'approved_kaprodi', 'completed']);

test('daftar BA staf menampilkan jumlah atribut lengkap dibanding total (N-05, STF-10)', function () {
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id, ...penilaianLengkap()]);

    $lain = PengajuanYudisium::factory()->create([
        'user_id' => User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'program_studi_id' => $this->prodi->id])->id,
        'yudisium_event_id' => $this->event->id,
    ]);
    $this->beritaAcara->pengajuan()->attach($lain->id);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson("/api/staf-akademik/berita-acara?yudisium_event_id={$this->event->id}")
        ->assertOk()
        ->assertJsonPath('data.0.id', $this->beritaAcara->id)
        ->assertJsonPath('data.0.jumlah_mahasiswa', 2)
        ->assertJsonPath('data.0.jumlah_atribut_lengkap', 1)
        ->assertJsonMissingPath('data.0.mahasiswa');
});

test('detail BA staf berisi tabel mahasiswa dengan predikat dan status atribut (N-05, STF-11)', function () {
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id, ...penilaianLengkap(['predikat' => null])]);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}")
        ->assertOk()
        ->assertJsonPath('data.mahasiswa.0.nama', 'Ani')
        ->assertJsonPath('data.mahasiswa.0.predikat', null)
        ->assertJsonPath('data.mahasiswa.0.status_atribut', 'belum_lengkap');
});

test('catatan pengembalian pejabat bisa dilihat per dokumen BA (STF-13)', function () {
    BeritaAcaraApproval::factory()->create([
        'berita_acara_id' => $this->beritaAcara->id,
        'role' => 'kaprodi',
        'user_id' => $this->staf->id,
        'status' => BeritaAcaraApproval::STATUS_REJECTED,
        'catatan' => 'Predikat Ani salah',
        'acted_at' => now(),
    ]);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/catatan")
        ->assertOk()
        ->assertJsonPath('data.catatan_pejabat.0.role', 'kaprodi')
        ->assertJsonPath('data.catatan_pejabat.0.catatan', 'Predikat Ani salah');
});

test('mahasiswa melihat draft BA prodinya secara read-only (MHS-07)', function () {
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me/berita-acara')
        ->assertOk()
        ->assertJsonPath('data.id', $this->beritaAcara->id)
        ->assertJsonPath('data.mahasiswa.0.nama', 'Ani');
});

test('mahasiswa tanpa BA mendapat data kosong (MHS-07)', function () {
    $this->beritaAcara->pengajuan()->detach();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me/berita-acara')
        ->assertOk()
        ->assertJsonPath('data', null);
});
