<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->mahasiswa = User::factory()->create([
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => ProgramStudi::factory()->create()->id,
        'nama' => 'Ani Lestari',
        'nomor_induk' => '22/111111/SV/00001',
    ]);

    $form = Form::factory()->create();
    $this->fieldJudul = FormField::create(['form_id' => $form->id, 'field_name' => 'Judul TA', 'data_type' => 'freetext', 'is_required' => true, 'order_position' => 1]);
    $this->fieldTranskrip = FormField::create(['form_id' => $form->id, 'field_name' => 'Transkrip', 'data_type' => 'pdf', 'is_required' => true, 'order_position' => 2]);

    $this->event = YudisiumEvent::factory()->create([
        'form_id' => $form->id,
        'tgl_buka' => now()->subDay(),
        'tgl_tutup' => now()->addWeek(),
        'is_active' => true,
    ]);

    $this->pathLama = "pengajuan-dokumen/{$this->mahasiswa->id}/lama.pdf";
    Storage::disk('local')->put($this->pathLama, 'lama');

    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'submitted',
        'submitted_at' => now()->subHour(),
    ]);
    PengajuanFieldValue::create(['pengajuan_id' => $this->pengajuan->id, 'form_field_id' => $this->fieldJudul->id, 'value' => 'Judul Lama']);
    PengajuanFieldValue::create(['pengajuan_id' => $this->pengajuan->id, 'form_field_id' => $this->fieldTranskrip->id, 'value' => $this->pathLama]);
});

test('antrean pengajuan bisa dicari lewat nama atau NIM (STF-03)', function () {
    $lain = User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'nama' => 'Budi', 'nomor_induk' => '22/999999/SV/00009']);
    PengajuanYudisium::factory()->create(['user_id' => $lain->id, 'yudisium_event_id' => $this->event->id, 'status' => 'submitted', 'submitted_at' => now()]);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/staf-akademik/pengajuan?q=111111')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.user.nama', 'Ani Lestari');

    $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/staf-akademik/pengajuan')
        ->assertJsonPath('data.data.0.user.nama', 'Budi');
});

test('staf mengembalikan pengajuan dengan catatan dan dicatat di riwayat (STF-05)', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/kembalikan", ['catatan' => 'Transkrip buram'])
        ->assertOk()
        ->assertJsonPath('data.status', 'dikembalikan')
        ->assertJsonPath('data.catatan_pengembalian', 'Transkrip buram');

    $riwayat = RiwayatPerubahan::where('pengajuan_id', $this->pengajuan->id)->sole();
    expect($riwayat->jenis)->toBe('dikembalikan')
        ->and($riwayat->catatan)->toBe('Transkrip buram');
});

test('pengajuan yang sudah ditandai benar tidak bisa dikembalikan', function () {
    $this->pengajuan->update(['status' => 'final_checked_akademik']);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/kembalikan", ['catatan' => 'x'])
        ->assertStatus(409);
});

test('staf mengganti identitas dan file; file lama tetap ada dan perubahan dicatat (STF-06)', function () {
    $pathBaru = $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/uploads', ['file' => UploadedFile::fake()->create('baru.pdf', 50, 'application/pdf')])
        ->json('data.file_path');

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/field-values", [
            'field_values' => [
                ['form_field_id' => $this->fieldJudul->id, 'value' => 'Judul Baru'],
                ['form_field_id' => $this->fieldTranskrip->id, 'value' => $pathBaru],
            ],
        ])
        ->assertOk();

    expect($this->pengajuan->fieldValues()->pluck('value', 'form_field_id')->all())
        ->toBe([$this->fieldJudul->id => 'Judul Baru', $this->fieldTranskrip->id => $pathBaru]);
    Storage::disk('local')->assertExists($this->pathLama);

    $detail = RiwayatPerubahan::where('pengajuan_id', $this->pengajuan->id)->sole()->detail()->where('field', 'Transkrip')->sole();
    expect($detail->nilai_lama)->toBe($this->pathLama)
        ->and($detail->nilai_baru)->toBe($pathBaru);
});

test('staf tidak bisa memakai file yang bukan hasil upload', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/field-values", [
            'field_values' => [['form_field_id' => $this->fieldTranskrip->id, 'value' => 'pengajuan-dokumen/999/palsu.pdf']],
        ])
        ->assertUnprocessable();
});

test('mahasiswa memperbaiki pengajuan yang dikembalikan lalu kembali ke antrean (MHS-06)', function () {
    $this->pengajuan->update(['status' => 'dikembalikan', 'catatan_pengembalian' => 'Judul salah']);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->putJson('/api/pengajuan', [
            'field_values' => [
                ['form_field_id' => $this->fieldJudul->id, 'value' => 'Judul Diperbaiki'],
                ['form_field_id' => $this->fieldTranskrip->id, 'value' => $this->pathLama],
            ],
        ])
        ->assertOk();

    expect($this->pengajuan->fresh()->status)->toBe('submitted');
});

test('perbaikan ditolak kalau periode sudah tutup (K-42)', function () {
    $this->pengajuan->update(['status' => 'dikembalikan']);
    $this->event->update(['tgl_tutup' => now()->subMinute()]);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->putJson('/api/pengajuan', [
            'field_values' => [['form_field_id' => $this->fieldJudul->id, 'value' => 'Telat']],
        ])
        ->assertStatus(409);

    expect($this->pengajuan->fresh()->status)->toBe('dikembalikan');
});
