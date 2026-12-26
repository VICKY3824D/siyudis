<?php

use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->prodi = ProgramStudi::factory()->create();
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $this->prodi->id,
    ]);
    $this->event = YudisiumEvent::factory()->create([
        'is_active' => true,
        'tgl_buka' => now()->subDay(),
        'tgl_tutup' => now()->addWeek(),
    ]);
});

function buatPengajuan(string $status = 'submitted'): PengajuanYudisium
{
    return PengajuanYudisium::factory()->create([
        'user_id' => test()->mahasiswa->id,
        'yudisium_event_id' => test()->event->id,
        'status' => $status,
    ]);
}

function masukkanKeBa(PengajuanYudisium $pengajuan, string $status, array $pivot = [], array $atribut = []): BeritaAcara
{
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => test()->event->id,
        'program_studi_id' => test()->prodi->id,
        'diajukan_by' => test()->staf->id,
        'status' => $status,
        ...$atribut,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id, $pivot);

    return $beritaAcara;
}

function tracker(): array
{
    return test()->actingAs(test()->mahasiswa, 'sanctum')
        ->getJson('/api/mahasiswa/dashboard')
        ->assertOk()
        ->json('data.tracker');
}

test('mahasiswa tanpa pengajuan melihat tombol ajukan saat periode buka (MHS-01)', function () {
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/mahasiswa/dashboard')
        ->assertOk()
        ->assertJsonPath('data.periode_aktif.id', $this->event->id)
        ->assertJsonPath('data.periode_aktif.sedang_buka', true)
        ->assertJsonPath('data.pengajuan', null)
        ->assertJsonPath('data.bisa_mengajukan', true)
        ->assertJsonPath('data.tracker', null);
});

test('pengajuan yang baru masuk berada di tahap verifikasi (MHS-02)', function () {
    buatPengajuan();

    $tracker = tracker();

    expect($tracker['tahap_aktif'])->toBe(2)
        ->and($tracker['flags'])->toBe([])
        ->and(collect($tracker['tahapan'])->pluck('status')->all())
        ->toBe(['selesai', 'berjalan', 'belum', 'belum', 'belum', 'belum', 'belum']);
});

test('pengajuan dikembalikan memberi flag perbaiki (MHS-02)', function () {
    buatPengajuan('dikembalikan');

    expect(tracker())->tahap_aktif->toBe(2)->flags->toBe(['perbaiki']);
});

test('draft BA yang dikirim memberi flag tinjau draft di tahap 3 (MHS-02)', function () {
    masukkanKeBa(buatPengajuan('final_checked_akademik'), 'draft', ['status_konfirmasi' => 'menunggu'], ['draft_dikirim_at' => now()]);

    expect(tracker())->tahap_aktif->toBe(3)->flags->toBe(['tinjau_draft']);
});

test('BA ditolak pejabat kembali ke tahap 3 tanpa menampilkan catatan pejabat', function () {
    masukkanKeBa(buatPengajuan('final_checked_akademik'), 'ditolak', [], ['catatan_revisi_internal' => 'Nomor surat salah']);

    $tracker = tracker();

    expect($tracker['tahap_aktif'])->toBe(3)
        ->and($tracker['keterangan'])->toContain('dikembalikan pejabat')
        ->and($tracker['keterangan'])->not->toContain('Nomor surat salah');
});

test('BA menunggu Manit berada di tahap 5 (MHS-02, K-10)', function () {
    masukkanKeBa(buatPengajuan('final_checked_akademik'), 'approved_kaprodi');

    expect(tracker()['tahap_aktif'])->toBe(5);
});

test('BA terbit menyelesaikan semua tahap dan memberi flag unduh BA (MHS-02)', function () {
    masukkanKeBa(buatPengajuan('completed'), 'completed');

    $tracker = tracker();

    expect($tracker['flags'])->toBe(['unduh_ba'])
        ->and(collect($tracker['tahapan'])->pluck('status')->unique()->all())->toBe(['selesai']);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/mahasiswa/dashboard')
        ->assertJsonPath('data.bisa_mengajukan', false)
        ->assertJsonPath('data.berita_acara.status', 'completed');
});

test('detail pengajuan sendiri menyertakan tracker (MHS-05)', function () {
    buatPengajuan();

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me')
        ->assertOk()
        ->assertJsonPath('data.tracker.tahap_aktif', 2);
});

test('detail pengajuan sendiri menyertakan tanggal selesai tiap tahap dari cycle BA yang berjalan', function () {
    $this->travelTo('2026-12-01 09:00:00');
    $pengajuan = buatPengajuan('confirmed_by_student');
    $beritaAcara = masukkanKeBa($pengajuan, 'approved_manit', [
        'status_konfirmasi' => BeritaAcara::KONFIRMASI_DIKONFIRMASI,
        'dikonfirmasi_at' => '2026-12-03 10:00:00',
    ], ['current_cycle' => 2]);

    $setujui = fn (int $cycle, string $role, string $waktu, string $status = BeritaAcaraApproval::STATUS_APPROVED) => BeritaAcaraApproval::factory()->create([
        'berita_acara_id' => $beritaAcara->id,
        'user_id' => $this->staf->id,
        'cycle' => $cycle,
        'role' => $role,
        'status' => $status,
        'acted_at' => $waktu,
    ]);
    $setujui(1, 'kaprodi', '2026-12-04 10:00:00');
    $setujui(1, 'manit', '2026-12-05 10:00:00', BeritaAcaraApproval::STATUS_REJECTED);
    $setujui(2, 'kaprodi', '2026-12-08 10:00:00');
    $setujui(2, 'manit', '2026-12-09 10:00:00');

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me')
        ->assertOk()
        ->assertJsonPath('data.verified_at', Carbon::parse('2026-12-01 09:00:00')->toISOString())
        ->assertJsonPath('data.student_confirmed_at', Carbon::parse('2026-12-03 10:00:00')->toISOString())
        ->assertJsonPath('data.kaprodi_approved_at', Carbon::parse('2026-12-08 10:00:00')->toISOString())
        ->assertJsonPath('data.manit_signed_at', Carbon::parse('2026-12-09 10:00:00')->toISOString())
        ->assertJsonPath('data.kadep_signed_at', null);
});

test('tanggal konfirmasi tidak dikirim selama mahasiswa belum memilih Data Benar', function () {
    $pengajuan = buatPengajuan('waiting_student_confirmation');
    masukkanKeBa($pengajuan, 'draft', [
        'status_konfirmasi' => BeritaAcara::KONFIRMASI_MENUNGGU,
        'dikonfirmasi_at' => now(),
    ]);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/me')
        ->assertOk()
        ->assertJsonPath('data.student_confirmed_at', null)
        ->assertJsonPath('data.kaprodi_approved_at', null);
});

test('dashboard memakai periode yang sedang dibuka walau ada periode aktif lain yang dibuat belakangan', function () {
    YudisiumEvent::factory()->create([
        'is_active' => true,
        'tgl_buka' => now()->addMonth(),
        'tgl_tutup' => now()->addMonths(2),
    ]);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/mahasiswa/dashboard')
        ->assertOk()
        ->assertJsonPath('data.periode_aktif.id', $this->event->id)
        ->assertJsonPath('data.bisa_mengajukan', true);
});
