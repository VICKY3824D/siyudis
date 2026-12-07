<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->admin = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'super_admin'])->id,
    ]);
    $this->stafAkademik = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id,
    ]);

    $this->form = Form::factory()->create();
    $this->field = FormField::create([
        'form_id' => $this->form->id,
        'field_name' => 'Transkrip Nilai',
        'data_type' => 'pdf',
        'is_required' => true,
        'order_position' => 1,
    ]);

    // Periode sudah ditutup: form tidak bisa diubah selama periode berjalan (K-28)
    $this->event = YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'is_active' => false]);

    $mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => ProgramStudi::factory()->create()->id,
    ]);

    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'submitted',
    ]);

    $this->jawaban = PengajuanFieldValue::create([
        'pengajuan_id' => $this->pengajuan->id,
        'form_field_id' => $this->field->id,
        'value' => 'uploads/transkrip.pdf',
    ]);
});

test('hapus field yang sudah punya jawaban hanya soft delete dan jawabannya tetap ada', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->form->id}/fields/{$this->field->id}")
        ->assertOk();

    $this->assertSoftDeleted('form_fields', ['id' => $this->field->id]);
    $this->assertDatabaseHas('pengajuan_field_values', ['id' => $this->jawaban->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/forms/{$this->form->id}/fields")
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('jawaban dari field yang sudah dihapus tetap menampilkan nama field di detail pengajuan', function () {
    $this->field->delete();

    $this->actingAs($this->stafAkademik, 'sanctum')
        ->getJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}")
        ->assertOk()
        ->assertJsonPath('data.field_values.0.form_field.field_name', 'Transkrip Nilai');
});

test('hapus field tanpa jawaban menghapus permanen', function () {
    $fieldKosong = FormField::create([
        'form_id' => $this->form->id,
        'field_name' => 'Catatan Tambahan',
        'data_type' => 'freetext',
        'order_position' => 2,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->form->id}/fields/{$fieldKosong->id}")
        ->assertOk();

    $this->assertDatabaseMissing('form_fields', ['id' => $fieldKosong->id]);
});

test('hapus form yang dipakai periode ditolak 409 dan tidak menghapus apa pun', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->form->id}")
        ->assertStatus(409)
        ->assertJsonPath('status', 'error');

    $this->assertDatabaseHas('forms', ['id' => $this->form->id]);
    $this->assertDatabaseHas('yudisium_events', ['id' => $this->event->id]);
    $this->assertDatabaseHas('pengajuan_yudisium', ['id' => $this->pengajuan->id]);
    $this->assertDatabaseHas('pengajuan_field_values', ['id' => $this->jawaban->id]);
});

test('hapus form yang belum dipakai periode tetap bisa', function () {
    $formBaru = Form::factory()->create();

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$formBaru->id}")
        ->assertOk();

    $this->assertDatabaseMissing('forms', ['id' => $formBaru->id]);
});

test('database menolak penghapusan form yang dipakai periode', function () {
    expect(fn () => $this->form->delete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('yudisium_events', ['id' => $this->event->id]);
});

test('database menolak penghapusan permanen field yang punya jawaban', function () {
    expect(fn () => $this->field->forceDelete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('pengajuan_field_values', ['id' => $this->jawaban->id]);
});

test('database menolak penghapusan periode yang punya pengajuan', function () {
    expect(fn () => $this->event->delete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('pengajuan_yudisium', ['id' => $this->pengajuan->id]);
});
