<?php

use App\Models\GuideDocument;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    $this->user = collect(['mahasiswa', 'staf_akademik', 'super_admin', 'kaprodi'])
        ->mapWithKeys(fn (string $role) => [$role => User::factory()->create(['role_id' => Role::factory()->create(['name' => $role])->id])]);
});

function unggahPanduan(User $user, string $kategori, string $namaFile = 'panduan.pdf')
{
    return test()->actingAs($user, 'sanctum')->post('/api/panduan', [
        'kategori' => $kategori,
        'file' => UploadedFile::fake()->create($namaFile, 200, 'application/pdf'),
    ], ['Accept' => 'application/json']);
}

test('staf mengunggah template mahasiswa ke disk private (STF-18)', function () {
    unggahPanduan($this->user['staf_akademik'], 'template_form_pengajuan')
        ->assertCreated()
        ->assertJsonPath('data.audience', 'mahasiswa')
        ->assertJsonPath('data.judul', 'Form Pengajuan Yudisium')
        ->assertJsonMissingPath('data.file_path');

    Storage::disk('local')->assertExists(GuideDocument::sole()->file_path);
});

test('unggah ulang mengganti dokumen lama dan menghapus filenya', function () {
    unggahPanduan($this->user['staf_akademik'], 'panduan_pengajuan', 'lama.pdf');
    $pathLama = GuideDocument::sole()->file_path;

    unggahPanduan($this->user['staf_akademik'], 'panduan_pengajuan', 'baru.pdf')->assertOk();

    expect(GuideDocument::count())->toBe(1)
        ->and(GuideDocument::sole()->nama_file_asli)->toBe('baru.pdf');
    Storage::disk('local')->assertMissing($pathLama);
});

test('hanya super admin yang bisa mengunggah panduan penggunaan (SA-10)', function () {
    unggahPanduan($this->user['staf_akademik'], 'panduan_penggunaan')->assertForbidden();
    unggahPanduan($this->user['super_admin'], 'panduan_penggunaan')->assertCreated();
});

test('staf yang merangkap super admin bisa mengunggah dan menghapus panduan penggunaan', function () {
    $staf = $this->user['staf_akademik'];
    $staf->roles()->attach($this->user['super_admin']->role_id);

    unggahPanduan($staf, 'panduan_penggunaan')->assertCreated();

    $this->actingAs($staf, 'sanctum')
        ->deleteJson('/api/panduan/'.GuideDocument::sole()->id)
        ->assertNoContent();
});

test('mahasiswa tidak bisa mengunggah dan file selain PDF ditolak', function () {
    unggahPanduan($this->user['mahasiswa'], 'panduan_pengajuan')->assertForbidden();

    $this->actingAs($this->user['staf_akademik'], 'sanctum')
        ->post('/api/panduan', [
            'kategori' => 'panduan_pengajuan',
            'file' => UploadedFile::fake()->create('panduan.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});

test('daftar dan unduhan mengikuti audience role (MHS-11)', function () {
    $mahasiswaDoc = GuideDocument::factory()->create();
    $penggunaan = GuideDocument::factory()->panduanPenggunaan()->create();
    Storage::disk('local')->put($mahasiswaDoc->file_path, '%PDF-mahasiswa');
    Storage::disk('local')->put($penggunaan->file_path, '%PDF-penggunaan');

    $this->actingAs($this->user['mahasiswa'], 'sanctum')
        ->getJson('/api/panduan')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kategori', 'panduan_pengajuan');

    $this->actingAs($this->user['kaprodi'], 'sanctum')
        ->getJson('/api/panduan')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kategori', 'panduan_penggunaan');

    $this->actingAs($this->user['staf_akademik'], 'sanctum')
        ->getJson('/api/panduan')
        ->assertJsonCount(2, 'data');

    $this->actingAs($this->user['mahasiswa'], 'sanctum')
        ->get("/api/panduan/{$mahasiswaDoc->id}/unduh")
        ->assertOk();

    $this->actingAs($this->user['mahasiswa'], 'sanctum')
        ->getJson("/api/panduan/{$penggunaan->id}/unduh")
        ->assertForbidden();
});

test('pengelola menghapus dokumen beserta filenya', function () {
    $dokumen = GuideDocument::factory()->panduanPenggunaan()->create();
    Storage::disk('local')->put($dokumen->file_path, '%PDF');

    $this->actingAs($this->user['staf_akademik'], 'sanctum')
        ->deleteJson("/api/panduan/{$dokumen->id}")
        ->assertForbidden();

    $this->actingAs($this->user['super_admin'], 'sanctum')
        ->deleteJson("/api/panduan/{$dokumen->id}")
        ->assertNoContent();

    expect(GuideDocument::count())->toBe(0);
    Storage::disk('local')->assertMissing($dokumen->file_path);
});

test('panduan butuh login', function () {
    $this->getJson('/api/panduan')->assertUnauthorized();
});
