<?php

use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('super admin dapat melihat template berita acara', function () {
    $superAdminRole = Role::factory()->create(['name' => 'super_admin']);
    $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
    $prodi = ProgramStudi::factory()->create(['berita_acara_template' => '<h1>Test Template</h1>']);

    actingAs($superAdmin, 'sanctum')
        ->getJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template")
        ->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'data' => [
                'template' => '<h1>Test Template</h1>',
            ],
        ]);
});

test('super admin dapat mengupdate template berita acara', function () {
    $superAdminRole = Role::factory()->create(['name' => 'super_admin']);
    $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
    $prodi = ProgramStudi::factory()->create();

    $newTemplate = templateLengkap();

    actingAs($superAdmin, 'sanctum')
        ->putJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template", [
            'template' => $newTemplate,
        ])
        ->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'message' => 'Template berita acara berhasil diperbarui',
        ]);

    expect($prodi->fresh()->berita_acara_template)->toBe($newTemplate);
});

test('template dengan tag script ditolak', function () {
    $superAdminRole = Role::factory()->create(['name' => 'super_admin']);
    $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
    $prodi = ProgramStudi::factory()->create();

    actingAs($superAdmin, 'sanctum')
        ->putJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template", [
            'template' => '<script>alert("xss")</script>',
        ])
        ->assertStatus(422)
        ->assertJson([
            'status' => 'error',
            'message' => 'Template tidak boleh mengandung tag <script>',
        ]);
});

test('template dengan placeholder tidak dikenal ditolak', function () {
    $superAdminRole = Role::factory()->create(['name' => 'super_admin']);
    $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
    $prodi = ProgramStudi::factory()->create();

    actingAs($superAdmin, 'sanctum')
        ->putJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template", [
            'template' => '<h1>{{invalid_placeholder}}</h1>',
        ])
        ->assertStatus(422)
        ->assertJsonFragment([
            'status' => 'error',
        ]);
});

function templateLengkap(string $judul = '{{prodi}}'): string
{
    return "<h1>{$judul}</h1><p>{{periode}}</p>{{tabel_mahasiswa}}"
        .'{{ttd_kaprodi}}{{nama_kaprodi}}{{ttd_manit}}{{nama_manit}}{{ttd_kadep}}{{nama_kadep}}';
}

test('template tanpa placeholder wajib ditolak (SA-09, usulan K-19)', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();

    actingAs($superAdmin, 'sanctum')
        ->putJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template", [
            'template' => '<h1>{{prodi}}</h1>{{tabel_mahasiswa}}',
        ])
        ->assertStatus(422)
        ->assertJsonPath('required_placeholders.0', '{{tabel_mahasiswa}}');

    expect($prodi->fresh()->berita_acara_template)->toBeNull();
});

test('ganti template menaikkan versi dan status jadi aktif (SA-09, usulan K-19)', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();
    $url = "/api/admin/program-studi/{$prodi->id}/berita-acara-template";

    actingAs($superAdmin, 'sanctum')->getJson($url)
        ->assertJsonPath('data.status_template', 'default')
        ->assertJsonPath('data.versi', 0);

    actingAs($superAdmin, 'sanctum')->putJson($url, ['template' => templateLengkap()])->assertOk();
    actingAs($superAdmin, 'sanctum')->putJson($url, ['template' => templateLengkap('BA {{prodi}}')])
        ->assertJsonPath('data.versi', 2);

    actingAs($superAdmin, 'sanctum')->getJson($url)
        ->assertJsonPath('data.status_template', 'aktif');
});

test('preview template memakai data contoh tanpa menyimpan (SA-09, usulan K-19)', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create(['nama_prodi' => 'Prodi Contoh']);

    actingAs($superAdmin, 'sanctum')
        ->postJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template/preview", ['template' => templateLengkap()])
        ->assertOk()
        ->assertJsonPath('data.html', fn (string $html) => str_contains($html, '<h1>Prodi Contoh</h1>') && ! str_contains($html, '{{'));

    expect($prodi->fresh()->berita_acara_template)->toBeNull();
});

test('nama file dan waktu unggah template tersimpan dan dikembalikan (SA-09)', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();
    $url = "/api/admin/program-studi/{$prodi->id}/berita-acara-template";
    $this->travelTo('2026-09-02 15:30:00');

    actingAs($superAdmin, 'sanctum')
        ->putJson($url, ['template' => templateLengkap(), 'file_name' => 'ba-template-trpl-2026.html'])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'ba-template-trpl-2026.html')
        ->assertJsonPath('data.updated_at', '2026-09-02T08:30:00.000000Z');

    $this->travelTo('2026-09-05 17:00:00');
    actingAs($superAdmin, 'sanctum')->putJson($url, ['template' => templateLengkap()])->assertOk();

    actingAs($superAdmin, 'sanctum')->getJson($url)
        ->assertJsonPath('data.file_name', 'ba-template-trpl-2026.html')
        ->assertJsonPath('data.updated_at', '2026-09-02T08:30:00.000000Z')
        ->assertJsonPath('data.versi', 1);
});

test('unggah ulang isi yang sama dengan nama file lain hanya memperbarui metadata', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();
    $url = "/api/admin/program-studi/{$prodi->id}/berita-acara-template";
    actingAs($superAdmin, 'sanctum')->putJson($url, ['template' => templateLengkap(), 'file_name' => 'lama.html']);
    $this->travelTo('2026-09-05 17:00:00');

    actingAs($superAdmin, 'sanctum')
        ->putJson($url, ['template' => templateLengkap(), 'file_name' => 'baru.html'])
        ->assertJsonPath('data.file_name', 'baru.html')
        ->assertJsonPath('data.updated_at', '2026-09-05T10:00:00.000000Z')
        ->assertJsonPath('data.versi', 1);
});

test('kembali ke template bawaan menghapus nama file dan waktu unggah', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();
    $url = "/api/admin/program-studi/{$prodi->id}/berita-acara-template";
    actingAs($superAdmin, 'sanctum')->putJson($url, ['template' => templateLengkap(), 'file_name' => 'ba.html']);

    actingAs($superAdmin, 'sanctum')
        ->putJson($url, ['template' => null, 'file_name' => 'ba.html'])
        ->assertOk()
        ->assertJsonPath('data.status_template', 'default')
        ->assertJsonPath('data.file_name', null)
        ->assertJsonPath('data.updated_at', null);
});

test('nama file template lebih dari 255 karakter ditolak', function () {
    $superAdmin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $prodi = ProgramStudi::factory()->create();

    actingAs($superAdmin, 'sanctum')
        ->putJson("/api/admin/program-studi/{$prodi->id}/berita-acara-template", [
            'template' => templateLengkap(),
            'file_name' => str_repeat('a', 252).'.html',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file_name');

    expect($prodi->fresh()->berita_acara_template)->toBeNull();
});
