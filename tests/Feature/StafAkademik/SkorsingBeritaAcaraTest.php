<?php

use App\Jobs\KirimNotifikasiJob;
use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\Skorsing;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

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
        'periode' => 'November 2026',
    ]);

    $this->diskors = mahasiswaDiDraftBa('Budi');
    $this->lainnya = mahasiswaDiDraftBa('Citra');
});

function mahasiswaDiDraftBa(string $nama): PengajuanYudisium
{
    $mahasiswa = User::factory()->create([
        'role_id' => test()->roleMahasiswa->id,
        'program_studi_id' => test()->prodi->id,
        'nama' => $nama,
    ]);
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => test()->event->id,
        'status' => 'final_checked_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $pengajuan->id,
        'predikat' => 'Sangat Memuaskan',
        'jenis_tes_bahasa_inggris' => 'TOEFL',
        'status_kode_etik' => 'Bersih',
    ]);
    test()->beritaAcara->pengajuan()->attach($pengajuan->id, ['status_konfirmasi' => BeritaAcara::KONFIRMASI_DIKONFIRMASI]);

    return $pengajuan;
}

/**
 * @param  array<string, mixed>  $override
 * @return array<string, mixed>
 */
function payloadSkorsing(array $override = []): array
{
    return [
        'pengajuan_ids' => [test()->diskors->id],
        'durasi' => 4,
        'satuan' => 'bulan',
        'alasan' => 'Pelanggaran kode etik berdasarkan catatan Kaprodi',
        ...$override,
    ];
}

function skorsingOleh(User $pelaku, array $override = []): TestResponse
{
    return test()->actingAs($pelaku, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara/'.test()->beritaAcara->id.'/skorsing', payloadSkorsing($override));
}

test('staf mengeluarkan mahasiswa dari draft BA karena skorsing tanpa menghapus datanya (STF-19)', function () {
    skorsingOleh($this->staf)
        ->assertOk()
        ->assertJsonPath('data.jumlah_mahasiswa', 1)
        ->assertJsonPath('data.jumlah_skorsing', 1)
        ->assertJsonPath('data.mahasiswa_skorsing.0.nama', 'Budi')
        ->assertJsonPath('data.mahasiswa_skorsing.0.tanggal_berakhir', '2027-03-03');

    expect($this->beritaAcara->pengajuan()->pluck('pengajuan_yudisium.id')->all())->toBe([$this->lainnya->id])
        ->and($this->diskors->fresh()->status)->toBe('skorsing')
        ->and($this->diskors->dataBeritaAcara()->exists())->toBeTrue();

    $skorsing = Skorsing::sole();
    expect($skorsing->pengajuan_id)->toBe($this->diskors->id)
        ->and($skorsing->berita_acara_id)->toBe($this->beritaAcara->id)
        ->and($skorsing->tanggal_mulai->toDateString())->toBe('2026-11-03')
        ->and($skorsing->alasan)->toBe('Pelanggaran kode etik berdasarkan catatan Kaprodi')
        ->and($skorsing->dibuat_by)->toBe($this->staf->id);
});

test('tanggal berakhir dihitung dari tanggal dokumen BA sesuai satuan durasi', function (int $durasi, string $satuan, string $tanggalSurat, string $berakhir) {
    $this->beritaAcara->update(['tanggal_surat' => $tanggalSurat]);

    skorsingOleh($this->staf, ['durasi' => $durasi, 'satuan' => $satuan])->assertOk();

    expect(Skorsing::sole()->tanggal_berakhir->toDateString())->toBe($berakhir);
})->with([
    'hari' => [10, 'hari', '2026-11-03', '2026-11-13'],
    'minggu' => [2, 'minggu', '2026-11-03', '2026-11-17'],
    'bulan' => [4, 'bulan', '2026-11-03', '2027-03-03'],
    'bulan tidak meluap' => [1, 'bulan', '2027-01-31', '2027-02-28'],
]);

test('tanggal berakhir yang diedit manual dipakai apa adanya', function () {
    skorsingOleh($this->staf, ['tanggal_berakhir' => '2027-06-30'])->assertOk();

    expect(Skorsing::sole()->tanggal_berakhir->toDateString())->toBe('2027-06-30');
});

test('skorsing dicatat di riwayat dan diberitahukan ke mahasiswa', function () {
    Queue::fake([KirimNotifikasiJob::class]);

    skorsingOleh($this->staf)->assertOk();

    $riwayat = RiwayatPerubahan::where('jenis', 'skorsing')->sole();
    expect($riwayat->pengajuan_id)->toBe($this->diskors->id)
        ->and($riwayat->user_id)->toBe($this->staf->id)
        ->and($riwayat->catatan)->toBe('Pelanggaran kode etik berdasarkan catatan Kaprodi')
        ->and($riwayat->detail()->pluck('nilai_baru', 'field')->all())
        ->toBe(['durasi' => '4', 'satuan' => 'bulan', 'tanggal_berakhir' => '2027-03-03']);

    $email = NotificationLog::where('jenis', 'skorsing')->where('kanal', 'email')->sole();
    expect($email->user_id)->toBe($this->diskors->user_id)
        ->and($email->pesan)->toContain('3 Maret 2027')
        ->and($email->pesan)->toContain('Pelanggaran kode etik');
    Queue::assertPushed(KirimNotifikasiJob::class, 1);
});

test('skorsing tidak mengubah konfirmasi mahasiswa lain sehingga BA tetap bisa diajukan', function () {
    $this->beritaAcara->update(['draft_dikirim_at' => now()]);

    skorsingOleh($this->staf)->assertOk();

    expect($this->beritaAcara->pengajuan()->sole()->pivot->status_konfirmasi)->toBe('dikonfirmasi');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan")
        ->assertOk()
        ->assertJsonPath('data.status', 'diajukan');
});

test('skorsing ditolak sebelum konfigurasi dokumen BA disimpan', function (string $kolom) {
    $this->beritaAcara->update([$kolom => null]);

    skorsingOleh($this->staf)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Simpan konfigurasi dokumen berita acara (nomor, tanggal, dan periode) terlebih dahulu.');

    expect(Skorsing::count())->toBe(0)
        ->and($this->diskors->fresh()->status)->toBe('final_checked_akademik');
})->with(['nomor_surat', 'tanggal_surat', 'periode']);

test('skorsing ditolak saat BA sudah diajukan atau terbit', function (string $status) {
    $this->beritaAcara->update(['status' => $status]);

    skorsingOleh($this->staf)->assertConflict();

    expect($this->beritaAcara->pengajuan()->count())->toBe(2);
})->with(['diajukan', 'approved_kaprodi', 'completed']);

test('skorsing bisa dilakukan saat BA dikembalikan pejabat', function () {
    $this->beritaAcara->update(['status' => 'ditolak']);

    skorsingOleh($this->staf)->assertOk();

    expect($this->diskors->fresh()->status)->toBe('skorsing');
});

test('input skorsing divalidasi', function (array $override, string $field, string $pesan) {
    skorsingOleh($this->staf, $override)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field => $pesan]);
})->with([
    'tanpa mahasiswa' => [['pengajuan_ids' => []], 'pengajuan_ids', 'Pilih minimal satu mahasiswa.'],
    'durasi nol' => [['durasi' => 0], 'durasi', 'Durasi skorsing minimal 1.'],
    'satuan tidak dikenal' => [['satuan' => 'abad'], 'satuan', 'Satuan durasi harus hari, minggu, bulan, atau tahun.'],
    'tanpa alasan' => [['alasan' => ''], 'alasan', 'Keterangan atau alasan skorsing wajib diisi.'],
    'berakhir sebelum tanggal dokumen' => [['tanggal_berakhir' => '2026-11-02'], 'tanggal_berakhir', 'Tanggal berakhir skorsing tidak boleh sebelum tanggal dokumen berita acara.'],
]);

test('mahasiswa yang bukan anggota BA ditolak tanpa mengubah apa pun', function () {
    $orangLuar = PengajuanYudisium::factory()->create([
        'user_id' => User::factory()->create(['role_id' => $this->roleMahasiswa->id])->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'final_checked_akademik',
    ]);

    skorsingOleh($this->staf, ['pengajuan_ids' => [$this->diskors->id, $orangLuar->id]])
        ->assertUnprocessable();

    expect(Skorsing::count())->toBe(0)
        ->and($this->beritaAcara->pengajuan()->count())->toBe(2);
});

test('mahasiswa yang diskors tidak bisa di-checklist lagi', function () {
    skorsingOleh($this->staf)->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->diskors->id}/checklist")
        ->assertConflict();

    expect($this->beritaAcara->pengajuan()->count())->toBe(1);
});

test('super admin juga bisa menandai skorsing', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);

    skorsingOleh($superAdmin)->assertOk();
});

test('mahasiswa tidak bisa menandai skorsing', function () {
    skorsingOleh($this->lainnya->user)->assertForbidden();
});
