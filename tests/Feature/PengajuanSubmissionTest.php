<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->roleMahasiswa = Role::factory()->create(['name' => 'mahasiswa']);
    $this->prodi = ProgramStudi::factory()->create();
    $this->mahasiswa = User::factory()->create([
        'role_id' => $this->roleMahasiswa->id,
        'program_studi_id' => $this->prodi->id,
        'nomor_induk' => '24/123456/SV/00001',
    ]);

    $this->form = Form::factory()->create();
    $this->transkrip = FormField::create(['form_id' => $this->form->id, 'field_name' => 'Transkrip', 'data_type' => 'pdf', 'is_required' => true, 'order_position' => 1]);
    $this->ijazahD3 = FormField::create(['form_id' => $this->form->id, 'field_name' => 'Ijazah D3', 'data_type' => 'pdf', 'is_required' => true, 'khusus_alih_program' => true, 'order_position' => 2]);
    FormField::create(['form_id' => $this->form->id, 'field_name' => 'Khusus 2022', 'data_type' => 'pdf', 'angkatan' => [2022], 'order_position' => 3]);

    $this->event = YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'tgl_buka' => now()->subDay(),
        'tgl_tutup' => now()->addWeek(),
        'is_active' => true,
    ]);
});

function unggahDokumen(User $user): string
{
    return test()->actingAs($user, 'sanctum')
        ->postJson('/api/uploads', ['file' => UploadedFile::fake()->create('dok.pdf', 100, 'application/pdf')])
        ->assertCreated()
        ->json('data.file_path');
}

function payloadPengajuan(array $nilai, array $tambahan = []): array
{
    return [
        'yudisium_event_id' => test()->event->id,
        'field_values' => collect($nilai)->map(fn ($value, $fieldId) => ['form_field_id' => $fieldId, 'value' => $value])->values()->all(),
        'pakta_integritas' => true,
        ...$tambahan,
    ];
}

test('active form memfilter dokumen per angkatan dari NIM dan menandai dokumen alih program (MHS-03)', function () {
    $fields = collect($this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/pengajuan/active-form')
        ->assertOk()
        ->json('data.fields'));

    expect($fields->pluck('field_name')->all())->toBe(['Transkrip', 'Ijazah D3'])
        ->and($fields->firstWhere('field_name', 'Ijazah D3')['khusus_alih_program'])->toBeTrue();
});

test('upload dokumen disimpan di disk private dalam folder milik user (B2)', function () {
    $path = unggahDokumen($this->mahasiswa);

    expect($path)->toStartWith("pengajuan-dokumen/{$this->mahasiswa->id}/");
    Storage::disk('local')->assertExists($path);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('submit berhasil dengan dokumen milik sendiri; dokumen alih program hanya wajib untuk alih program (MHS-04)', function () {
    $path = unggahDokumen($this->mahasiswa);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $path]))
        ->assertCreated();
});

test('mahasiswa alih program wajib mengunggah dokumen khusus alih program', function () {
    $path = unggahDokumen($this->mahasiswa);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $path], ['alih_program' => true]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["field_{$this->ijazahD3->id}"]);
});

test('submit tanpa pakta integritas ditolak 422', function () {
    $path = unggahDokumen($this->mahasiswa);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $path], ['pakta_integritas' => false]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['pakta_integritas']);
});

test('dokumen milik user lain atau URL publik ditolak', function () {
    $lain = User::factory()->create(['role_id' => $this->roleMahasiswa->id, 'program_studi_id' => $this->prodi->id]);
    $pathLain = unggahDokumen($lain);

    foreach ([$pathLain, 'http://localhost/storage/pengajuan-dokumen/x.pdf'] as $nilai) {
        $this->actingAs($this->mahasiswa, 'sanctum')
            ->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $nilai]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["field_{$this->transkrip->id}"]);
    }
});

test('submit bersamaan mengembalikan 409, bukan 500 (MHS-04)', function () {
    $path = unggahDokumen($this->mahasiswa);

    // Simulasikan request lain yang menyimpan pengajuan tepat setelah pengecekan duplikat
    PengajuanYudisium::creating(function (PengajuanYudisium $pengajuan) {
        DB::table('pengajuan_yudisium')->insert([
            'user_id' => $pengajuan->user_id,
            'yudisium_event_id' => $pengajuan->yudisium_event_id,
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $path]))
        ->assertStatus(409)
        ->assertJsonPath('message', 'Anda sudah pernah submit pengajuan yudisium');
});

test('dokumen hanya bisa dibuka pemilik dan staf akademik', function () {
    $path = unggahDokumen($this->mahasiswa);
    $this->actingAs($this->mahasiswa, 'sanctum')->postJson('/api/pengajuan', payloadPengajuan([$this->transkrip->id => $path]))->assertCreated();
    $fieldValue = PengajuanFieldValue::sole();

    expect($fieldValue->dokumen_url)->toEndWith("/api/pengajuan-dokumen/{$fieldValue->id}");

    $this->actingAs($this->mahasiswa, 'sanctum')->get("/api/pengajuan-dokumen/{$fieldValue->id}")->assertOk();

    $staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->actingAs($staf, 'sanctum')->get("/api/pengajuan-dokumen/{$fieldValue->id}")->assertOk();

    $lain = User::factory()->create(['role_id' => $this->roleMahasiswa->id]);
    $this->actingAs($lain, 'sanctum')->get("/api/pengajuan-dokumen/{$fieldValue->id}")->assertForbidden();
});

test('command memindahkan dokumen lama dari disk public ke private', function () {
    Storage::disk('public')->put('pengajuan-dokumen/lama.pdf', 'isi lama');
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'submitted',
    ]);
    $fieldValue = PengajuanFieldValue::create([
        'pengajuan_id' => $pengajuan->id,
        'form_field_id' => $this->transkrip->id,
        'value' => 'http://localhost/storage/pengajuan-dokumen/lama.pdf',
    ]);

    $this->artisan('dokumen:pindahkan-ke-private', ['--dry-run' => true])->assertSuccessful();
    Storage::disk('public')->assertExists('pengajuan-dokumen/lama.pdf');

    $this->artisan('dokumen:pindahkan-ke-private')->assertSuccessful();

    $pathBaru = "pengajuan-dokumen/{$this->mahasiswa->id}/lama.pdf";
    expect($fieldValue->fresh()->value)->toBe($pathBaru);
    Storage::disk('local')->assertExists($pathBaru);
    Storage::disk('public')->assertMissing('pengajuan-dokumen/lama.pdf');
});
