<?php

use App\Models\BeritaAcara;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\Skorsing;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * Skorsing dari popout super admin (alur FE). Akun mahasiswa tetap aktif, tetapi ia tidak bisa
 * mengajukan ulang selama masa skorsing.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-11-10');

    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $this->prodi = ProgramStudi::factory()->create();
    $this->event = YudisiumEvent::factory()->create();
    $this->mahasiswa = User::factory()->create([
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi->id,
        'is_active' => true,
    ]);
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'checking_akademik',
    ]);
});

function skorsDariPopout(array $override = []): TestResponse
{
    return test()->actingAs(test()->superAdmin, 'sanctum')->postJson('/api/admin/skorsing', [
        'user_id' => test()->mahasiswa->id,
        'durasi' => 1,
        'satuan' => 'Bulan',
        'alasan' => 'Pelanggaran kode etik',
        ...$override,
    ]);
}

test('skorsing dari popout super admin tidak menonaktifkan akun dan mengeluarkan dari draft BA', function () {
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->superAdmin->id,
        'status' => 'draft',
    ]);
    $beritaAcara->pengajuan()->attach($this->pengajuan->id);

    skorsDariPopout(['tanggal_mulai' => '2027-01-31'])
        ->assertCreated()
        ->assertJsonPath('data.tanggal_berakhir', '2027-02-28')
        ->assertJsonPath('data.satuan', 'bulan')
        ->assertJsonPath('data.berita_acara_id', $beritaAcara->id);

    expect($this->mahasiswa->fresh()->is_active)->toBeTruthy()
        ->and($this->pengajuan->fresh()->status)->toBe('skorsing')
        ->and($beritaAcara->pengajuan()->count())->toBe(0)
        ->and(RiwayatPerubahan::where('jenis', 'skorsing')->count())->toBe(1);
});

test('mahasiswa yang diskorsing tetap bisa melihat info skorsing tapi tidak bisa mengajukan ulang', function () {
    skorsDariPopout()->assertCreated();

    $this->actingAs($this->mahasiswa, 'sanctum')->getJson('/api/pengajuan/me')
        ->assertOk()
        ->assertJsonPath('data.is_skorsing', true)
        ->assertJsonPath('data.skorsing_selesai_at', '2026-12-10')
        ->assertJsonPath('data.alasan_skorsing', 'Pelanggaran kode etik');

    $periodeBerikutnya = YudisiumEvent::factory()->create();
    expect($this->pengajuan->fresh()->load('skorsingTerakhir')->bolehDaftarUlangDi($periodeBerikutnya))->toBeFalse();
});

test('skorsing ditolak untuk mahasiswa yang BA-nya sudah diajukan atau yang masih diskorsing', function () {
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->superAdmin->id,
        'status' => 'diajukan',
    ]);
    $beritaAcara->pengajuan()->attach($this->pengajuan->id);

    skorsDariPopout()->assertConflict();
    expect(Skorsing::count())->toBe(0);

    $beritaAcara->update(['status' => 'draft']);
    skorsDariPopout()->assertCreated();
    skorsDariPopout()->assertConflict();
    expect(Skorsing::count())->toBe(1);
});

test('skorsing ditolak untuk akun bukan mahasiswa atau mahasiswa tanpa pengajuan', function () {
    skorsDariPopout(['user_id' => $this->superAdmin->id])->assertUnprocessable();

    $tanpaPengajuan = User::factory()->create(['role_id' => $this->roleMahasiswa->id]);
    skorsDariPopout(['user_id' => $tanpaPengajuan->id])->assertUnprocessable();

    expect(Skorsing::count())->toBe(0);
});

test('durasi skorsing bisa diubah dan tercatat di riwayat', function () {
    $id = skorsDariPopout()->json('data.id');

    $this->actingAs($this->superAdmin, 'sanctum')
        ->putJson("/api/admin/skorsing/{$id}", ['durasi' => 2, 'satuan' => 'minggu', 'alasan' => 'Pelanggaran kode etik'])
        ->assertOk()
        ->assertJsonPath('data.tanggal_berakhir', '2026-11-24');

    expect(RiwayatPerubahan::where('jenis', 'skorsing')->count())->toBe(2);
});

test('skorsing yang dicabut berakhir hari ini, hilang dari daftar, dan mahasiswa daftar ulang di periode berikutnya', function () {
    $id = skorsDariPopout()->json('data.id');

    $this->actingAs($this->superAdmin, 'sanctum')->getJson('/api/admin/skorsing')->assertOk()->assertJsonCount(1, 'data');

    $this->actingAs($this->superAdmin, 'sanctum')
        ->deleteJson("/api/admin/skorsing/{$id}")
        ->assertOk()
        ->assertJsonPath('data.tanggal_berakhir', '2026-11-10')
        ->assertJsonPath('data.berjalan', false);

    $this->actingAs($this->superAdmin, 'sanctum')->getJson('/api/admin/skorsing')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->superAdmin, 'sanctum')->deleteJson("/api/admin/skorsing/{$id}")->assertConflict();

    $pengajuan = $this->pengajuan->fresh()->load('skorsingTerakhir');
    expect($pengajuan->bolehDaftarUlangDi($this->event))->toBeFalse()
        ->and($pengajuan->bolehDaftarUlangDi(YudisiumEvent::factory()->create()))->toBeTrue();
});

test('daftar skorsing menyertakan nim mahasiswa yang dibaca FE', function () {
    $this->mahasiswa->update(['nomor_induk' => '22/900003/SV/90003']);
    skorsDariPopout();

    $this->actingAs($this->superAdmin, 'sanctum')
        ->getJson('/api/admin/skorsing')
        ->assertOk()
        ->assertJsonPath('data.0.nim', '22/900003/SV/90003')
        ->assertJsonPath('data.0.nomor_induk', '22/900003/SV/90003');
});

test('staf akademik juga bisa skorsing, mahasiswa tidak', function () {
    $staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);

    $this->actingAs($this->mahasiswa, 'sanctum')->getJson('/api/admin/skorsing')->assertForbidden();
    $this->actingAs($staf, 'sanctum')->getJson('/api/admin/skorsing')->assertOk();
});

test('durasi skorsing dalam tahun dari popout FE tidak meluap', function () {
    $id = skorsDariPopout()->json('data.id');

    $this->actingAs($this->superAdmin, 'sanctum')
        ->putJson("/api/admin/skorsing/{$id}", ['durasi' => 1, 'satuan' => 'Tahun', 'tanggal_mulai' => '2028-02-29', 'alasan' => 'Pelanggaran kode etik'])
        ->assertOk()
        ->assertJsonPath('data.satuan', 'tahun')
        ->assertJsonPath('data.tanggal_berakhir', '2029-02-28');
});
