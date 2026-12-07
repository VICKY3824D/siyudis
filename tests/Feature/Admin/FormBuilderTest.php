<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    $this->admin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $this->form = Form::factory()->create();
    $this->fieldInti = FormField::create([
        'form_id' => $this->form->id,
        'field_name' => 'NIM',
        'data_type' => 'freetext',
        'is_system' => true,
        'is_required' => true,
        'order_position' => 1,
    ]);
});

function fieldBaru(array $atribut = []): array
{
    return array_merge([
        'field_name' => 'Sertifikat TOEFL',
        'data_type' => 'pdf',
        'is_required' => true,
    ], $atribut);
}

test('section field ditentukan dari tipenya', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->form->id}/fields", fieldBaru())
        ->assertCreated()
        ->assertJsonPath('data.section', 'dokumen');

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->form->id}/fields", fieldBaru(['field_name' => 'Judul TA', 'data_type' => 'freetext']))
        ->assertCreated()
        ->assertJsonPath('data.section', 'identitas');
});

test('unggah dokumen di section identitas dan teks di section dokumen ditolak (K-38)', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->form->id}/fields", fieldBaru(['section' => 'identitas']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['section']);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->form->id}/fields", fieldBaru(['data_type' => 'freetext', 'section' => 'dokumen']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['section']);
});

test('field inti tidak bisa dihapus atau diubah atribut kuncinya, tapi deskripsi boleh', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->form->id}/fields/{$this->fieldInti->id}")
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/forms/{$this->form->id}/fields/{$this->fieldInti->id}", ['data_type' => 'pdf'])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/forms/{$this->form->id}/fields/{$this->fieldInti->id}", ['field_desc' => 'NIM lengkap'])
        ->assertOk();

    expect($this->fieldInti->fresh())
        ->data_type->toBe('freetext')
        ->field_desc->toBe('NIM lengkap');
});

test('form dan field tidak bisa diubah selama periode berjalan (K-28)', function () {
    YudisiumEvent::factory()->create(['is_active' => true]);
    $field = FormField::create(['form_id' => $this->form->id, 'field_name' => 'KTM', 'data_type' => 'image', 'order_position' => 2]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->form->id}/fields", fieldBaru())
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/admin/forms/{$this->form->id}/fields/{$field->id}", ['field_name' => 'Kartu Mahasiswa'])
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->form->id}/fields/{$field->id}")
        ->assertStatus(409);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/forms/{$this->form->id}", ['nama_form' => 'Form Baru'])
        ->assertStatus(409);

    expect(FormField::count())->toBe(2);
});

test('pratinjau form memfilter field per prodi, angkatan, dan alih program (SA-08)', function () {
    $prodiA = ProgramStudi::factory()->create();
    $prodiB = ProgramStudi::factory()->create();

    foreach ([
        ['field_name' => 'Umum', 'data_type' => 'pdf'],
        ['field_name' => 'Khusus Prodi A', 'data_type' => 'pdf', 'program_studi_id' => $prodiA->id],
        ['field_name' => 'Khusus Prodi B', 'data_type' => 'pdf', 'program_studi_id' => $prodiB->id],
        ['field_name' => 'Angkatan 2022', 'data_type' => 'pdf', 'angkatan' => [2022]],
        ['field_name' => 'Ijazah D3', 'data_type' => 'pdf', 'khusus_alih_program' => true],
    ] as $urutan => $atribut) {
        FormField::create([...$atribut, 'form_id' => $this->form->id, 'order_position' => $urutan + 2]);
    }

    $response = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/forms/{$this->form->id}/preview?program_studi_id={$prodiA->id}&angkatan=2024")
        ->assertOk();

    expect(collect($response->json('data.dokumen'))->pluck('field_name')->all())->toBe(['Umum', 'Khusus Prodi A'])
        ->and(collect($response->json('data.identitas'))->pluck('field_name')->all())->toBe(['NIM']);

    $response = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/forms/{$this->form->id}/preview?program_studi_id={$prodiB->id}&angkatan=2022&alih_program=1")
        ->assertOk();

    expect(collect($response->json('data.dokumen'))->pluck('field_name')->all())
        ->toBe(['Umum', 'Khusus Prodi B', 'Angkatan 2022', 'Ijazah D3']);
});
