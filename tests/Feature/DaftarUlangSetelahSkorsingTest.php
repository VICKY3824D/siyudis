<?php

use App\Models\BeritaAcara;
use App\Models\Form;
use App\Models\FormField;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\Skorsing;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2027-03-10 09:00:00');

    $prodi = ProgramStudi::factory()->create();
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $prodi->id,
        'nomor_induk' => '22/123456/SV/00001',
    ]);

    $this->periodeLama = YudisiumEvent::factory()->create(['is_active' => false]);
    $this->pengajuanLama = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->periodeLama->id,
        'status' => 'skorsing',
    ]);

    $form = Form::factory()->create();
    $this->transkrip = FormField::create(['form_id' => $form->id, 'field_name' => 'Transkrip', 'data_type' => 'pdf', 'is_required' => true, 'order_position' => 1]);
    $this->periodeBaru = YudisiumEvent::factory()->create([
        'form_id' => $form->id,
        'tgl_buka' => now()->subDay(),
        'tgl_tutup' => now()->addWeek(),
        'is_active' => true,
    ]);
});

function skorsingBerakhir(string $tanggal): void
{
    Skorsing::factory()->create([
        'pengajuan_id' => test()->pengajuanLama->id,
        'tanggal_berakhir' => $tanggal,
    ]);
}

function daftarUlang(YudisiumEvent $event): TestResponse
{
    $path = test()->actingAs(test()->mahasiswa, 'sanctum')
        ->postJson('/api/uploads', ['file' => UploadedFile::fake()->create('transkrip.pdf', 100, 'application/pdf')])
        ->json('data.file_path');

    return test()->actingAs(test()->mahasiswa, 'sanctum')->postJson('/api/pengajuan', [
        'yudisium_event_id' => $event->id,
        'field_values' => [['form_field_id' => test()->transkrip->id, 'value' => $path]],
        'pakta_integritas' => true,
    ]);
}

test('mahasiswa mendaftar ulang dari awal setelah masa skorsing selesai (MHS-12)', function () {
    skorsingBerakhir('2027-03-10');

    $pengajuanBaru = daftarUlang($this->periodeBaru)->assertCreated()->json('data.pengajuan_id');

    expect(PengajuanYudisium::find($pengajuanBaru))
        ->yudisium_event_id->toBe($this->periodeBaru->id)
        ->status->toBe('submitted')
        ->and($this->pengajuanLama->fresh()->status)->toBe('skorsing');
});

test('daftar ulang ditolak selama masa skorsing', function () {
    skorsingBerakhir('2027-03-11');

    daftarUlang($this->periodeBaru)
        ->assertConflict()
        ->assertJsonPath('message', 'Kamu masih dalam masa skorsing sampai 11 Maret 2027.');

    expect(PengajuanYudisium::count())->toBe(1);
});

test('daftar ulang setelah skorsing hanya bisa di periode berikutnya', function () {
    skorsingBerakhir('2027-03-01');
    $this->pengajuanLama->update(['yudisium_event_id' => $this->periodeBaru->id]);

    daftarUlang($this->periodeBaru)
        ->assertConflict()
        ->assertJsonPath('message', 'Daftar ulang setelah skorsing hanya bisa di periode berikutnya.');
});

test('mahasiswa tanpa skorsing tetap tidak bisa mendaftar dua kali', function () {
    $this->pengajuanLama->update(['status' => 'completed']);

    daftarUlang($this->periodeBaru)
        ->assertConflict()
        ->assertJsonPath('message', 'Anda sudah pernah submit pengajuan yudisium');
});

test('dashboard menampilkan info skorsing dan tombol daftar ulang setelah skorsing selesai', function (string $berakhir, bool $bisaMengajukan) {
    skorsingBerakhir($berakhir);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/mahasiswa/dashboard')
        ->assertOk()
        ->assertJsonPath('data.bisa_mengajukan', $bisaMengajukan)
        ->assertJsonPath('data.skorsing.tanggal_berakhir', $berakhir)
        ->assertJsonPath('data.skorsing.sudah_berakhir', $bisaMengajukan)
        ->assertJsonPath('data.tracker.flags', ['skorsing']);
})->with([
    'masih skorsing' => ['2027-04-10', false],
    'skorsing selesai' => ['2027-03-10', true],
]);

test('pengajuan saya memberi tahu FE kapan form daftar ulang boleh dibuka', function (string $berakhir, bool $bisaMengajukan) {
    skorsingBerakhir($berakhir);

    $this->actingAs($this->mahasiswa, 'sanctum')->getJson('/api/pengajuan/me')
        ->assertOk()
        ->assertJsonPath('data.bisa_mengajukan', $bisaMengajukan)
        ->assertJsonPath('data.is_post_suspension', $bisaMengajukan)
        ->assertJsonPath('data.is_skorsing', ! $bisaMengajukan);
})->with([
    'skorsing selesai' => ['2027-03-01', true],
    'masih skorsing' => ['2027-04-01', false],
]);

test('pengajuan dikembalikan yang tidak diperbaiki sampai periodenya tutup boleh daftar ulang', function (bool $periodeLamaMasihBuka, int $status) {
    $this->pengajuanLama->update(['status' => 'dikembalikan']);
    $this->periodeLama->update([
        'is_active' => $periodeLamaMasihBuka,
        'tgl_buka' => now()->subMonth(),
        'tgl_tutup' => $periodeLamaMasihBuka ? now()->addDay() : now()->subDay(),
    ]);

    daftarUlang($this->periodeBaru)->assertStatus($status);
})->with([
    'periode lama sudah tutup' => [false, 201],
    'periode lama masih buka' => [true, 409],
]);

test('pengajuan yang ditandai benar setelah BA prodinya diajukan boleh daftar ulang', function (string $statusLama, bool $masukBa, int $status) {
    $this->pengajuanLama->update(['status' => $statusLama]);

    if ($masukBa) {
        $staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
        BeritaAcara::factory()->create([
            'yudisium_event_id' => $this->periodeLama->id,
            'program_studi_id' => $this->mahasiswa->program_studi_id,
            'diajukan_by' => $staf->id,
        ])->pengajuan()->attach($this->pengajuanLama->id);
    }

    daftarUlang($this->periodeBaru)->assertStatus($status);
})->with([
    'tidak masuk BA' => ['verified_akademik', false, 201],
    'sudah masuk BA' => ['verified_akademik', true, 409],
    'checklist akhir lama tanpa BA' => ['final_checked_akademik', false, 201],
]);

test('pengajuan lama yang sudah diganti pendaftaran baru tidak bisa di-checklist lagi', function () {
    $this->pengajuanLama->update(['status' => 'verified_akademik']);
    daftarUlang($this->periodeBaru)->assertCreated();
    $staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);

    $this->actingAs($staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuanLama->id}/checklist")
        ->assertConflict()
        ->assertJsonPath('message', 'Mahasiswa ini sudah mendaftar ulang; pengajuan lama hanya riwayat.');
});
