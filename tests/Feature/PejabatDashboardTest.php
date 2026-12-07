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

    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->manit = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'manit'])->id]);
    $this->kaprodi = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kaprodi'])->id, 'nama' => 'Kaprodi A']);

    $this->event = YudisiumEvent::factory()->create(['is_active' => true]);
    $this->prodiA = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi A']);
    $this->prodiB = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi B']);

    $this->baA = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodiA->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'approved_kaprodi',
    ]);
    BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodiB->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'diajukan',
    ]);

    foreach (['Ani' => '22/111/SV/1', 'Budi' => '22/222/SV/2'] as $nama => $nim) {
        $pengajuan = PengajuanYudisium::factory()->create([
            'user_id' => User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'nama' => $nama, 'nomor_induk' => $nim])->id,
            'yudisium_event_id' => $this->event->id,
        ]);
        DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id, 'predikat' => "Predikat {$nama}"]);
        $this->baA->pengajuan()->attach($pengajuan->id);
    }
});

test('dashboard menandai pejabat yang belum mengunggah tanda tangan (APR-02)', function () {
    $this->actingAs($this->manit, 'sanctum')
        ->getJson('/api/manit/berita-acara')
        ->assertOk()
        ->assertJsonPath('tanda_tangan_tersedia', false)
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.program_studi.nama_prodi', 'Prodi A');

    TandaTangan::create(['user_id' => $this->manit->id, 'file_path' => 'tanda-tangan/manit.png']);
    Storage::disk('public')->put('tanda-tangan/manit.png', 'ttd');

    $this->actingAs($this->manit->fresh(), 'sanctum')
        ->getJson('/api/manit/berita-acara')
        ->assertJsonPath('tanda_tangan_tersedia', true);
});

test('card status per prodi hanya memuat BA yang sudah sampai tahap pejabat (APR-03)', function () {
    $this->actingAs($this->manit, 'sanctum')
        ->getJson('/api/manit/berita-acara/status-prodi')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.program_studi.nama_prodi', 'Prodi A')
        ->assertJsonPath('data.0.menunggu_saya', true);
});

test('detail BA menampilkan banner tahap sebelumnya (APR-03)', function () {
    BeritaAcaraApproval::factory()->create([
        'berita_acara_id' => $this->baA->id,
        'role' => 'kaprodi',
        'user_id' => $this->kaprodi->id,
        'approver_nama' => 'Kaprodi A',
    ]);

    $this->actingAs($this->manit, 'sanctum')
        ->getJson("/api/manit/berita-acara/{$this->baA->id}")
        ->assertOk()
        ->assertJsonPath('tahap_sebelumnya.role', 'kaprodi')
        ->assertJsonPath('tahap_sebelumnya.approver_nama', 'Kaprodi A');
});

test('tabel mahasiswa BA bisa dicari dan dipaginasi (APR-03)', function () {
    $this->actingAs($this->manit, 'sanctum')
        ->getJson("/api/manit/berita-acara/{$this->baA->id}/mahasiswa?limit=1")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 2);

    $this->actingAs($this->manit, 'sanctum')
        ->getJson("/api/manit/berita-acara/{$this->baA->id}/mahasiswa?q=222")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama', 'Budi')
        ->assertJsonPath('data.0.predikat', 'Predikat Budi');
});
