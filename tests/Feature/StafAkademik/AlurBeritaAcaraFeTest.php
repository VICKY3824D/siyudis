<?php

use App\Models\BeritaAcara;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Testing\TestResponse;

/*
 * Alur cek data BA mengikuti FE (siyudis-fe 8b78b3c): tandai benar di halaman pengajuan,
 * lengkapi atribut dan kirim draft di halaman BA, mahasiswa konfirmasi, checklist akhir,
 * lalu ajukan ke Kaprodi dan simpan nomor. Body request disalin dari pemanggilan di FE.
 */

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
    ]);

    $this->mahasiswa = mahasiswaProdi();
    $this->pengajuan = pengajuanMasuk($this->mahasiswa);
});

function mahasiswaProdi(?ProgramStudi $prodi = null): User
{
    return User::factory()->create([
        'role_id' => test()->roleMahasiswa->id,
        'program_studi_id' => ($prodi ?? test()->prodi)->id,
    ]);
}

function pengajuanMasuk(User $mahasiswa): PengajuanYudisium
{
    return PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => test()->event->id,
        'status' => 'submitted',
    ]);
}

/**
 * Body dari handleVerifyAndSend di halaman pengajuan: tanpa jenis tes dan status kode etik.
 *
 * @return array<string, mixed>
 */
function penilaianHalamanPengajuan(float $ipk = 3.5): array
{
    return [
        'predikat_kelulusan' => 'Sangat Memuaskan',
        'predikat' => 'Sangat Memuaskan',
        'persen_nilai_d' => 5,
        'sks_ditempuh' => 144,
        'similarity_index' => 12,
        'skor_bahasa_inggris' => '520',
        'status_judul_pa' => 'disetujui',
        'status_bebas_pelanggaran' => true,
        'ipk' => $ipk,
    ];
}

/**
 * @return array<string, mixed>
 */
function penilaianLengkapAlurFe(float $ipk = 3.5): array
{
    return [
        ...penilaianHalamanPengajuan($ipk),
        'jenis_tes_bahasa_inggris' => 'TOEFL',
        'status_kode_etik' => 'Bersih',
    ];
}

function simpanPenilaian(PengajuanYudisium $pengajuan, array $body): void
{
    test()->actingAs(test()->staf, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$pengajuan->id}/penilaian", $body)
        ->assertOk();
}

function tandaiBenarDiHalamanPengajuan(PengajuanYudisium $pengajuan, float $ipk = 3.5): void
{
    simpanPenilaian($pengajuan, penilaianHalamanPengajuan($ipk));

    test()->actingAs(test()->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$pengajuan->id}/checklist")
        ->assertOk();
}

function kirimDraftDariHalamanBa(PengajuanYudisium $pengajuan): TestResponse
{
    return test()->actingAs(test()->staf, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara/'.test()->beritaAcara->id.'/kirim-draft', [
            'pengajuan_id' => $pengajuan->id,
            'yudisium_event_id' => test()->event->id,
            'program_studi_id' => test()->prodi->id,
        ]);
}

function siapDikonfirmasi(PengajuanYudisium $pengajuan): void
{
    tandaiBenarDiHalamanPengajuan($pengajuan);
    simpanPenilaian($pengajuan, penilaianLengkapAlurFe());
    kirimDraftDariHalamanBa($pengajuan)->assertOk();
}

function statusKonfirmasiDiBa(PengajuanYudisium $pengajuan): ?string
{
    return test()->beritaAcara->pengajuan()->whereKey($pengajuan->id)->first()?->pivot->status_konfirmasi;
}

/**
 * @return array<string, mixed>
 */
function bodyAjukanFe(): array
{
    return [
        'yudisium_event_id' => test()->event->id,
        'program_studi_id' => test()->prodi->id,
        'pengajuan_ids' => [test()->pengajuan->id],
    ];
}

test('alur FE lengkap dari tandai benar sampai BA diajukan ke Kaprodi dan nomor disimpan', function () {
    tandaiBenarDiHalamanPengajuan($this->pengajuan);

    expect($this->pengajuan->fresh()->status)->toBe('verified_akademik')
        ->and($this->beritaAcara->pengajuan()->whereKey($this->pengajuan->id)->exists())->toBeTrue()
        ->and(statusKonfirmasiDiBa($this->pengajuan))->toBeNull()
        ->and(NotificationLog::count())->toBe(0);

    kirimDraftDariHalamanBa($this->pengajuan)->assertOk();

    expect($this->pengajuan->fresh()->status)->toBe('waiting_student_confirmation')
        ->and(statusKonfirmasiDiBa($this->pengajuan))->toBe('menunggu')
        ->and(NotificationLog::where('user_id', $this->mahasiswa->id)->where('kanal', NotificationLog::KANAL_EMAIL)->count())->toBe(1);

    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();
    expect($this->pengajuan->fresh()->status)->toBe('confirmed_by_student');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk();
    expect($this->pengajuan->fresh()->status)->toBe('final_checked_akademik');

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}/ajukan", bodyAjukanFe())
        ->assertOk()
        ->assertJsonPath('data.status', 'diajukan');

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}", [
            'nomor_surat' => '001/BA/TRPL/2026',
            'nomor_dokumen' => '001/BA/TRPL/2026',
            'tanggal_surat' => '2026-11-03',
            'tanggal_dokumen' => '2026-11-03',
            'periode' => 'November 2026',
        ])
        ->assertOk();

    expect($this->beritaAcara->fresh())
        ->status->toBe('diajukan')
        ->nomor_surat->toBe('001/BA/TRPL/2026');
});

test('kirim draft ditolak selama atribut BA mahasiswa belum lengkap', function () {
    simpanPenilaian($this->pengajuan, [...penilaianHalamanPengajuan(), 'predikat_kelulusan' => null, 'predikat' => null]);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk();

    kirimDraftDariHalamanBa($this->pengajuan)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Lengkapi atribut berita acara mahasiswa ini terlebih dahulu.');
});

test('daftar pengajuan staf memuat ID dan status BA untuk tiap mahasiswa', function () {
    $belumMasukBa = pengajuanMasuk(mahasiswaProdi());
    tandaiBenarDiHalamanPengajuan($this->pengajuan);

    $data = collect($this->actingAs($this->staf, 'sanctum')->getJson('/api/staf-akademik/pengajuan')->assertOk()->json('data.data'))
        ->keyBy('id');

    expect($data[$this->pengajuan->id])->toMatchArray(['berita_acara_id' => $this->beritaAcara->id, 'berita_acara_status' => 'draft'])
        ->and($data[$belumMasukBa->id])->toMatchArray(['berita_acara_id' => $this->beritaAcara->id, 'berita_acara_status' => 'draft']);
});

test('daftar pengajuan staf memuat nomor, tanggal surat, dan periode BA prodi masing-masing', function () {
    $prodiLain = ProgramStudi::factory()->create();
    $pengajuanProdiLain = pengajuanMasuk(mahasiswaProdi($prodiLain));
    $this->beritaAcara->update(['nomor_surat' => '10001/UN1/SV.2.6/DTEDI/PK.04.00/2026', 'tanggal_surat' => '2026-06-30', 'periode' => 'Periode I']);
    BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $prodiLain->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'draft',
        'nomor_surat' => '10002/UN1/SV.2.6/DTEDI/PK.04.00/2026',
        'tanggal_surat' => '2026-07-01',
        'periode' => 'Periode II',
    ]);

    $data = collect($this->actingAs($this->staf, 'sanctum')->getJson('/api/staf-akademik/pengajuan')->assertOk()->json('data.data'))
        ->keyBy('id');

    expect($data[$this->pengajuan->id])->toMatchArray(['nomor_surat' => '10001/UN1/SV.2.6/DTEDI/PK.04.00/2026', 'tanggal_surat' => '2026-06-30', 'periode_berita_acara' => 'Periode I'])
        ->and($data[$pengajuanProdiLain->id])->toMatchArray(['nomor_surat' => '10002/UN1/SV.2.6/DTEDI/PK.04.00/2026', 'tanggal_surat' => '2026-07-01', 'periode_berita_acara' => 'Periode II']);
});

test('catatan revisi mahasiswa, staf memperbaiki data dan tandai benar lagi, lalu draft dikirim ulang', function () {
    siapDikonfirmasi($this->pengajuan);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan/me/berita-acara/catatan-revisi', ['catatan' => 'IPK salah', 'pernyataan' => true])
        ->assertOk();
    expect($this->pengajuan->fresh()->status)->toBe('student_revision_requested');

    // Tombol tandai benar di FE selalu tampil, jadi checklist ulang tidak boleh gagal
    simpanPenilaian($this->pengajuan, penilaianLengkapAlurFe(3.75));
    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/checklist")
        ->assertOk();

    kirimDraftDariHalamanBa($this->pengajuan)->assertOk();

    expect($this->pengajuan->fresh()->status)->toBe('waiting_student_confirmation')
        ->and(statusKonfirmasiDiBa($this->pengajuan))->toBe('menunggu');
});

test('kirim draft per mahasiswa ditolak untuk mahasiswa prodi lain', function () {
    $prodiLain = pengajuanMasuk(mahasiswaProdi(ProgramStudi::factory()->create()));
    simpanPenilaian($prodiLain, penilaianLengkapAlurFe());

    kirimDraftDariHalamanBa($prodiLain)->assertUnprocessable();

    expect($prodiLain->fresh()->status)->toBe('checking_akademik')
        ->and($this->beritaAcara->pengajuan()->count())->toBe(0);
});

test('ajukan lewat endpoint store tetap menunggu konfirmasi semua mahasiswa', function () {
    siapDikonfirmasi($this->pengajuan);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara', bodyAjukanFe())
        ->assertUnprocessable()
        ->assertJsonCount(1, 'masalah');

    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/berita-acara', bodyAjukanFe())
        ->assertCreated()
        ->assertJsonPath('data.id', $this->beritaAcara->id)
        ->assertJsonPath('data.status', 'diajukan');
});

test('data yang diubah staf saat BA dikembalikan pejabat harus dikonfirmasi ulang mahasiswa', function () {
    siapDikonfirmasi($this->pengajuan);
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan/me/berita-acara/konfirmasi')->assertOk();
    $this->beritaAcara->update(['status' => 'ditolak']);

    simpanPenilaian($this->pengajuan, penilaianLengkapAlurFe(3.11));

    expect($this->pengajuan->fresh()->status)->toBe('waiting_student_confirmation')
        ->and(statusKonfirmasiDiBa($this->pengajuan))->toBe('menunggu');
});
