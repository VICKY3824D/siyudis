<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    foreach (['TRPL', 'TRI', 'TRE', 'TRIK'] as $kode) {
        ProgramStudi::factory()->create(['nama_prodi' => "Prodi ({$kode})"]);
    }

    $this->admin = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'super_admin'])->id]);
    $this->template = Form::factory()->create(['nama_form' => 'Form Yudisium']);
    FormField::create(['form_id' => $this->template->id, 'field_name' => 'NIM', 'data_type' => 'freetext', 'is_system' => true, 'order_position' => 1]);
    FormField::create(['form_id' => $this->template->id, 'field_name' => 'Transkrip', 'data_type' => 'pdf', 'order_position' => 2]);
});

function buatPeriodeDariTemplate(Form $template): YudisiumEvent
{
    $id = test()->actingAs(test()->admin, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', [
            'form_id' => $template->id,
            'nama_event' => 'Yudisium Genap',
            'periode' => '2026/2027',
            'tgl_buka' => '2027-01-01 08:00:00',
            'tgl_tutup' => '2027-01-31 16:00:00',
        ])
        ->assertCreated()
        ->json('data.id');

    return YudisiumEvent::findOrFail($id);
}

test('periode baru memakai salinan form template (usulan T-21)', function () {
    $event = buatPeriodeDariTemplate($this->template);
    $snapshot = $event->form;

    expect($snapshot->id)->not->toBe($this->template->id)
        ->and($snapshot->is_snapshot)->toBeTrue()
        ->and($snapshot->sumber_form_id)->toBe($this->template->id)
        ->and($snapshot->fields->pluck('field_name')->all())->toBe(['NIM', 'Transkrip'])
        ->and($snapshot->fields->firstWhere('field_name', 'NIM')->is_system)->toBeTrue();
});

test('perubahan template setelah periode ditutup tidak mengubah form periode lama (usulan T-21)', function () {
    $event = buatPeriodeDariTemplate($this->template);
    $event->update(['is_active' => false]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$this->template->id}/fields", ['field_name' => 'Sertifikat Baru', 'data_type' => 'pdf'])
        ->assertCreated();

    expect($event->fresh()->form->fields->pluck('field_name')->all())->toBe(['NIM', 'Transkrip'])
        ->and($this->template->fields()->count())->toBe(3);
});

test('snapshot tidak muncul di daftar form builder dan tidak bisa diubah (usulan T-21)', function () {
    $event = buatPeriodeDariTemplate($this->template);
    $event->update(['is_active' => false]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/admin/forms')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->template->id);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/admin/forms/{$event->form_id}/fields", ['field_name' => 'Sisipan', 'data_type' => 'pdf'])
        ->assertStatus(409);
});

test('template yang salinannya dipakai periode tidak bisa dihapus (usulan T-21)', function () {
    $event = buatPeriodeDariTemplate($this->template);
    $event->update(['is_active' => false]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/forms/{$this->template->id}")
        ->assertStatus(409);
});
