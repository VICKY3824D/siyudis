<?php

use App\Models\DosenPembimbing;
use App\Models\Form;
use App\Models\FormField;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $this->mahasiswa = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id]);
});

test('user login melihat daftar dosen pembimbing aktif saja', function () {
    DosenPembimbing::factory()->create(['nama' => 'Dr. Aktif']);
    DosenPembimbing::factory()->nonaktif()->create(['nama' => 'Dr. Pensiun']);

    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/dosen-pembimbing')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama', 'Dr. Aktif');
});

test('super admin bisa menambah, mengubah, dan menghapus dosen pembimbing', function () {
    $prodi = ProgramStudi::factory()->create();

    $id = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/admin/dosen-pembimbing', ['nama' => 'Dr. Baru', 'nip' => '1987', 'program_studi_id' => $prodi->id])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/dosen-pembimbing/{$id}", ['nama' => 'Dr. Baru, M.T.', 'nip' => '1987'])
        ->assertOk()
        ->assertJsonPath('data.nama', 'Dr. Baru, M.T.');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/dosen-pembimbing/{$id}")
        ->assertOk();

    $this->assertDatabaseMissing('dosen_pembimbing', ['id' => $id]);
});

test('selain super admin tidak bisa mengelola dosen pembimbing', function () {
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->postJson('/api/admin/dosen-pembimbing', ['nama' => 'Dr. Iseng'])
        ->assertForbidden();
});

test('opsi field pilihan tunggal mengikuti master data kalau sumber_opsi diisi', function () {
    ProgramStudi::factory()->create(['nama_prodi' => 'Prodi Satu']);
    DosenPembimbing::factory()->create(['nama' => 'Dr. Ani']);
    DosenPembimbing::factory()->create(['nama' => 'Dr. Budi']);
    DosenPembimbing::factory()->nonaktif()->create(['nama' => 'Dr. Lama']);
    $form = Form::factory()->create();

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$form->id}/fields", [
            'field_name' => 'Dosen Pembimbing',
            'data_type' => 'single_option',
            'sumber_opsi' => 'dosen_pembimbing',
        ])
        ->assertCreated()
        ->assertJsonPath('data.options', ['Dr. Ani', 'Dr. Budi']);

    $prodiField = FormField::create([
        'form_id' => $form->id,
        'field_name' => 'Program Studi',
        'data_type' => 'single_option',
        'sumber_opsi' => 'program_studi',
        'order_position' => 2,
    ]);
    $manualField = FormField::create([
        'form_id' => $form->id,
        'field_name' => 'Ukuran Toga',
        'data_type' => 'single_option',
        'options' => ['S', 'M', 'L'],
        'order_position' => 3,
    ]);

    expect($prodiField->fresh()->options)->toBe(['Prodi Satu'])
        ->and($manualField->fresh()->options)->toBe(['S', 'M', 'L']);
});
